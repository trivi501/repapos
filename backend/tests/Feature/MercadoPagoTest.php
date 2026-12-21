<?php

namespace Tests\Feature;

use App\Models\SuscripcionPago;
use App\Models\Taller;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Pago de la suscripción con Mercado Pago. Los avisos no se creen: siempre se consulta el pago con su API. */
class MercadoPagoTest extends TestCase
{
    use RefreshDatabase;

    private Taller $taller;
    private User $admin;
    /** Lo que "tiene" Mercado Pago: ruta => respuesta. */
    private array $mp = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo('2026-12-21 10:00:00');
        config([
            'services.mercadopago.token' => 'APP_USR-x', 'services.mercadopago.taller_prueba' => null, 'services.stripe.secret' => null,
            'venta.precio_mensual' => 99, 'venta.precio_anual' => 999, 'app.url' => 'https://repapos.tech', 'app.frontend_url' => 'https://repapos.tech',
        ]);
        $this->taller = Taller::create(['nombre' => 'Taller A', 'estado' => Taller::PRUEBA, 'prueba_hasta' => '2026-12-10']);
        $this->admin = User::factory()->create(['taller_id' => $this->taller->id, 'email' => 'dueno@taller.test']);
        $this->admin->assignRole('Administrador');

        Http::fake(function ($p) {
            $ruta = str_replace('https://api.mercadopago.com/', '', explode('?', $p->url())[0]);
            $r = $this->mp[$p->method().' '.$ruta] ?? $this->mp[$ruta] ?? null;

            return $r === null ? Http::response(['message' => 'not found'], 404) : Http::response($r, is_array($r) ? ($r['_estado'] ?? 200) : 200);
        });
    }

    private function pagar(array $d = [])
    {
        return $this->actingAs($this->admin->fresh(), 'sanctum')
            ->postJson('/api/suscripcion/pagar', $d + ['plan' => 'mensual', 'automatico' => true, 'moneda' => 'MXN']);
    }

    private function aviso(string $tipo, string|int $id)
    {
        return $this->postJson('/api/mercadopago/aviso', ['type' => $tipo, 'action' => 'x', 'data' => ['id' => $id]]);
    }

    private function preapproval(string $estado = 'authorized', string $plan = 'mensual', string $id = 'pre1'): array
    {
        return ['id' => $id, 'status' => $estado, 'external_reference' => "repapos-{$this->taller->id}-{$plan}", 'init_point' => 'https://www.mercadopago.com.mx/tarjeta'];
    }

    private function cobro(int $pago, string $fecha, string $estado = 'approved', string $plan = 'mensual'): array
    {
        return ['id' => $pago + 1000, 'preapproval_id' => 'pre1', 'external_reference' => "repapos-{$this->taller->id}-{$plan}", 'currency_id' => 'MXN',
            'transaction_amount' => $plan === 'anual' ? '999.00' : '99.00', 'debit_date' => $fecha, 'payment' => ['id' => $pago, 'status' => $estado]];
    }

    private function pagoUnico(string $estado = 'approved', array $extra = []): array
    {
        return $extra + ['id' => 77, 'status' => $estado, 'external_reference' => "repapos-{$this->taller->id}-unico", 'transaction_amount' => 999, 'currency_id' => 'MXN'];
    }

    public function test_abre_el_cobro_automatico_con_el_correo_de_quien_paga(): void
    {
        $this->mp['POST preapproval'] = ['id' => 'pre1', 'init_point' => 'https://www.mercadopago.com.mx/autorizar'];
        $this->pagar(['correo' => 'otro@correo.test'])->assertOk()->assertJson(['url' => 'https://www.mercadopago.com.mx/autorizar']);
        $this->assertSame('pre1', $this->taller->fresh()->mp_pendiente);
        Http::assertSent(fn ($p) => $p['payer_email'] === 'otro@correo.test' && $p['auto_recurring']['frequency'] === 1
            && $p['auto_recurring']['transaction_amount'] == 99 && $p['external_reference'] === "repapos-{$this->taller->id}-mensual");

        // al abrir otro, el que quedó a medias se cancela para que no se pueda pagar doble
        $this->mp['POST preapproval']['id'] = 'pre2';
        $this->mp['PUT preapproval/pre1'] = ['status' => 'cancelled'];
        $this->pagar(['plan' => 'anual'])->assertOk();
        Http::assertSent(fn ($p) => $p->method() === 'PUT' && $p['status'] === 'cancelled');
        Http::assertSent(fn ($p) => $p->method() === 'POST' && ($p['auto_recurring']['frequency'] ?? 0) === 12 && $p['payer_email'] === 'dueno@taller.test');
        $this->assertSame('pre2', $this->taller->fresh()->mp_pendiente);
    }

    public function test_abre_el_pago_unico_del_anio(): void
    {
        $this->mp['checkout/preferences'] = ['init_point' => 'https://www.mercadopago.com.mx/pagar'];
        $this->pagar(['plan' => 'anual', 'automatico' => false])->assertOk()->assertJson(['url' => 'https://www.mercadopago.com.mx/pagar']);
        Http::assertSent(fn ($p) => $p['items'][0]['unit_price'] == 999 && $p['items'][0]['currency_id'] === 'MXN');
        $this->pagar(['automatico' => false])->assertStatus(422);
        $this->pagar(['moneda' => 'USD'])->assertStatus(422);   // sin Stripe no hay dólares
    }

    public function test_quien_no_puede_pagar_ni_cancelar(): void
    {
        $tecnico = User::factory()->create(['taller_id' => $this->taller->id]);
        $tecnico->assignRole('Tecnico');
        foreach (['pagar', 'portal', 'cancelar'] as $accion) {
            $this->actingAs($tecnico, 'sanctum')->postJson("/api/suscripcion/{$accion}", ['plan' => 'anual', 'automatico' => true, 'moneda' => 'MXN'])->assertForbidden();
        }
        $this->taller->update(['estado' => Taller::CORTESIA]);
        $this->pagar()->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_mientras_se_prueba_solo_paga_el_taller_indicado(): void
    {
        $this->mp['POST preapproval'] = ['id' => 'pre1', 'init_point' => 'https://x'];
        $this->app['env'] = 'production';
        config(['services.mercadopago.taller_prueba' => '9999']);
        $this->pagar()->assertForbidden();
        config(['services.mercadopago.taller_prueba' => null, 'services.mercadopago.token' => 'TEST-x']);
        $this->pagar()->assertForbidden();
        config(['services.mercadopago.taller_prueba' => (string) $this->taller->id]);
        $this->pagar(['correo' => 'comprador@testuser.com'])->assertOk();
    }

    public function test_en_pruebas_se_usa_el_correo_del_comprador_de_prueba(): void
    {
        $this->mp['POST preapproval'] = ['id' => 'pre1', 'init_point' => 'https://x'];
        config(['services.mercadopago.taller_prueba' => (string) $this->taller->id, 'services.mercadopago.correo_prueba' => null]);
        $this->pagar()->assertStatus(422);
        $this->pagar(['correo' => 'DUENO@taller.test'])->assertStatus(422);
        Http::assertNothingSent();

        config(['services.mercadopago.correo_prueba' => 'comprador@testuser.com']);
        $this->getJson('/api/suscripcion')->assertJsonPath('en_linea.correo', 'comprador@testuser.com');
        $this->pagar()->assertOk();
        Http::assertSent(fn ($p) => $p['payer_email'] === 'comprador@testuser.com');

        $this->taller->forceFill(['mp_pendiente' => null])->save();
        $this->mp['POST preapproval'] = ['_estado' => 400, 'message' => 'Both payer and collector must be real or test users'];
        $this->assertStringContainsString('Both payer', $this->pagar()->assertStatus(502)->json('message'));
    }

    public function test_el_pago_unico_se_abona_una_sola_vez_y_no_pierde_dias(): void
    {
        $this->taller->update(['prueba_hasta' => '2026-12-30']);
        $this->mp['v1/payments/77'] = $this->pagoUnico('pending');
        $this->aviso('payment', '77')->assertOk();
        $this->assertDatabaseCount('suscripcion_pagos', 0);   // OXXO: todavía no paga

        $this->mp['v1/payments/77'] = $this->pagoUnico();
        $this->aviso('payment', '77')->assertOk();
        $this->aviso('payment', 77)->assertOk();
        $this->assertDatabaseCount('suscripcion_pagos', 1);
        $this->assertSame('2027-12-30', $this->taller->fresh()->pagado_hasta->toDateString());
    }

    public function test_un_aviso_falso_no_activa_nada(): void
    {
        $this->aviso('payment', '123456')->assertOk();   // no existe en Mercado Pago
        $this->aviso('payment', '../users/me')->assertOk();
        $this->postJson('/api/mercadopago/aviso', ['type' => ['x'], 'data' => 'y'])->assertOk();
        $this->mp['v1/payments/88'] = $this->pagoUnico(extra: ['id' => 88, 'external_reference' => 'otra-cosa']);
        $this->aviso('payment', '88')->assertOk();
        $this->assertDatabaseCount('suscripcion_pagos', 0);
        $this->assertFalse($this->taller->fresh()->vigente());
    }

    public function test_si_mercado_pago_falla_se_pide_que_reintente(): void
    {
        $this->mp['v1/payments/77'] = ['_estado' => 500];
        $this->aviso('payment', '77')->assertStatus(500);
        $this->mp['POST preapproval'] = ['_estado' => 400, 'message' => 'detalle interno'];
        $r = $this->pagar()->assertStatus(502);
        $this->assertStringNotContainsString('interno', $r->json('message'));
    }

    public function test_autorizar_da_acceso_y_cada_cobro_renueva(): void
    {
        $this->travelTo('2027-01-31 10:00:00');
        $this->taller->forceFill(['mp_pendiente' => 'pre1'])->save();
        $this->mp['preapproval/pre1'] = $this->preapproval();
        $this->aviso('subscription_preapproval', 'pre1')->assertOk();
        $t = $this->taller->fresh();
        $this->assertTrue($t->vigente());   // entra desde que autoriza, aunque el primer cobro tarde
        $this->assertSame(['pre1', null], [$t->mp_suscripcion, $t->mp_pendiente]);
        $this->pagar()->assertStatus(422);

        $this->mp['authorized_payments/1001'] = $this->cobro(1, '2027-01-31T11:00:00.000-06:00');
        $this->aviso('subscription_authorized_payment', '1001')->assertOk();
        $this->aviso('subscription_authorized_payment', '1001')->assertOk();
        $this->assertSame('2027-03-03', $this->taller->fresh()->pagado_hasta->toDateString());

        $this->travelTo('2027-02-28 12:00:00');
        $this->mp['authorized_payments/1002'] = $this->cobro(2, '2027-02-28T11:00:00.000-06:00');
        $this->aviso('subscription_authorized_payment', '1002')->assertOk();
        $this->assertSame('2027-04-03', $this->taller->fresh()->pagado_hasta->toDateString());
        $this->assertDatabaseCount('suscripcion_pagos', 2);
    }

    public function test_el_cobro_puede_llegar_antes_que_la_autorizacion(): void
    {
        $this->taller->forceFill(['mp_pendiente' => 'pre1'])->save();
        $this->mp['authorized_payments/1001'] = $this->cobro(1, '2026-12-21', plan: 'anual');
        $this->aviso('subscription_authorized_payment', '1001')->assertOk();
        $this->mp['preapproval/pre1'] = $this->preapproval(plan: 'anual');
        $this->aviso('subscription_preapproval', 'pre1')->assertOk();
        $t = $this->taller->fresh();
        $this->assertSame('pre1', $t->mp_suscripcion);
        $this->assertSame('2027-12-24', $t->pagado_hasta->toDateString());
    }

    public function test_tarjeta_rechazada_cambiar_tarjeta_y_cancelar(): void
    {
        $this->taller->forceFill(['mp_suscripcion' => 'pre1', 'estado' => Taller::ACTIVO, 'pagado_hasta' => '2027-01-24'])->save();
        $this->mp['authorized_payments/1003'] = $this->cobro(3, '2026-12-21', 'rejected');
        $this->aviso('subscription_authorized_payment', '1003')->assertOk();
        $this->actingAs($this->admin->fresh(), 'sanctum')->getJson('/api/suscripcion')->assertOk()
            ->assertJsonPath('en_linea.cobro_fallido', true)->assertJsonPath('en_linea.mercado_pago', true)->assertJsonPath('en_linea.puede_pagar', false);

        $this->mp['GET preapproval/pre1'] = $this->preapproval();
        $this->postJson('/api/suscripcion/portal')->assertOk()->assertJson(['url' => 'https://www.mercadopago.com.mx/tarjeta']);

        $this->mp['PUT preapproval/pre1'] = ['_estado' => 500];
        $this->postJson('/api/suscripcion/cancelar')->assertStatus(502);
        $this->assertSame('pre1', $this->taller->fresh()->mp_suscripcion);

        $this->mp['PUT preapproval/pre1'] = ['status' => 'cancelled'];
        $this->postJson('/api/suscripcion/cancelar')->assertOk();
        $t = $this->taller->fresh();
        $this->assertNull($t->mp_suscripcion);
        $this->assertFalse($t->mp_fallido);
        $this->assertTrue($t->vigente());
    }

    public function test_al_volver_de_pagar_se_abona_sin_esperar_el_aviso(): void
    {
        $this->taller->forceFill(['mp_pendiente' => 'pre1'])->save();
        $this->mp['preapproval/pre1'] = $this->preapproval();
        $this->mp['authorized_payments/search'] = ['results' => [$this->cobro(1, '2026-12-21')]];
        $this->mp['v1/payments/search'] = ['results' => []];
        $this->actingAs($this->admin, 'sanctum')->getJson('/api/suscripcion?revisar=1')->assertOk()
            ->assertJsonPath('vigente', true)->assertJsonPath('pagos.0.importe', 99);

        // si Mercado Pago no responde, la pantalla sigue abriendo
        $this->mp = ['preapproval/pre1' => ['_estado' => 500]];
        $this->getJson('/api/suscripcion?revisar=1')->assertOk();
    }

    public function test_un_pago_no_levanta_la_suspension(): void
    {
        $this->taller->forceFill(['estado' => Taller::SUSPENDIDO, 'mp_pendiente' => 'pre1'])->save();
        $this->mp['v1/payments/77'] = $this->pagoUnico();
        $this->mp['preapproval/pre1'] = $this->preapproval();
        $this->aviso('payment', '77')->assertOk();
        $this->aviso('subscription_preapproval', 'pre1')->assertOk();
        $this->assertFalse($this->taller->fresh()->vigente());
        $this->assertSame(1, SuscripcionPago::count());
    }
}
