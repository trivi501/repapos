<?php

namespace Tests\Feature;

use App\Models\SuscripcionPago;
use App\Models\Taller;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Pago de la suscripción con Stripe: abrir el cobro y activar el plan cuando Stripe avisa. */
class StripeTest extends TestCase
{
    use RefreshDatabase;

    private Taller $taller;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo('2026-12-21 10:00:00');
        config([
            'services.stripe.secret' => 'sk_test_x', 'services.stripe.webhook_secret' => 'whsec_x',
            'venta.precio_mensual' => 99, 'venta.precio_anual' => 999, 'venta.precio_mensual_usd' => 6, 'venta.precio_anual_usd' => 60,
        ]);
        $this->taller = Taller::create(['nombre' => 'Taller A', 'estado' => Taller::PRUEBA, 'prueba_hasta' => '2026-12-10']);
        $this->admin = $this->usuario('Administrador');
    }

    private function usuario(string $rol): User
    {
        $u = User::factory()->create(['taller_id' => $this->taller->id]);
        $u->assignRole($rol);

        return $u;
    }

    private function conCliente(array $extra = []): void
    {
        $this->taller->forceFill(['stripe_cliente' => 'cus_1'] + $extra)->save();
    }

    private function fingirStripe(): void
    {
        Http::fake([
            '*/customers' => Http::response(['id' => 'cus_1']),
            '*/checkout/sessions' => Http::response(['url' => 'https://checkout.stripe.com/pagar']),
            '*/billing_portal/sessions' => Http::response(['url' => 'https://billing.stripe.com/portal']),
        ]);
    }

    private function pagar(array $d = [])
    {
        return $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/suscripcion/pagar', $d + ['plan' => 'mensual', 'automatico' => true, 'moneda' => 'MXN']);
    }

    private function aviso(string $tipo, array $objeto, bool $real = false, ?string $secreto = 'whsec_x', ?int $hora = null)
    {
        $cuerpo = json_encode(['type' => $tipo, 'livemode' => $real, 'data' => ['object' => $objeto]]);
        $hora ??= time();
        $firma = "t={$hora},v1=".hash_hmac('sha256', "{$hora}.{$cuerpo}", $secreto);

        return $this->call('POST', '/api/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $firma, 'CONTENT_TYPE' => 'application/json'], $cuerpo);
    }

    private function factura(string $id, string $inicio, string $fin, array $extra = []): array
    {
        return $extra + [
            'id' => $id, 'customer' => 'cus_1', 'amount_paid' => 9900, 'currency' => 'mxn', 'hosted_invoice_url' => 'https://invoice.stripe.com/x',
            'parent' => ['subscription_details' => ['subscription' => 'sub_1']],
            'lines' => ['data' => [['period' => ['start' => strtotime($inicio), 'end' => strtotime($fin)]]]],
        ];
    }

    private function sesion(string $id = 'cs_1', string $pago = 'paid'): array
    {
        return ['id' => $id, 'mode' => 'payment', 'payment_status' => $pago, 'customer' => 'cus_1', 'amount_total' => 99900, 'currency' => 'mxn', 'metadata' => ['plan' => 'anual']];
    }

    public function test_un_taller_vencido_abre_el_cobro_automatico(): void
    {
        $this->fingirStripe();
        $this->pagar()->assertOk()->assertJson(['url' => 'https://checkout.stripe.com/pagar']);
        $this->assertSame('cus_1', $this->taller->fresh()->stripe_cliente);
        Http::assertSent(fn ($p) => str_ends_with($p->url(), 'checkout/sessions')
            && $p['mode'] === 'subscription' && $p['line_items'][0]['price_data']['unit_amount'] === 9900
            && $p['line_items'][0]['price_data']['recurring']['interval'] === 'month' && $p['payment_method_types'] === ['card']);
    }

    public function test_el_anual_de_una_vez_acepta_oxxo_y_transferencia_solo_en_pesos(): void
    {
        $this->fingirStripe();
        $this->pagar(['plan' => 'anual', 'automatico' => false])->assertOk();
        $this->pagar(['plan' => 'anual', 'automatico' => false, 'moneda' => 'USD'])->assertOk();
        Http::assertSent(fn ($p) => ($p['mode'] ?? '') === 'payment' && $p['line_items'][0]['price_data']['unit_amount'] === 99900
            && $p['payment_method_types'] === ['card', 'oxxo', 'customer_balance']);
        Http::assertSent(fn ($p) => ($p['mode'] ?? '') === 'payment' && $p['line_items'][0]['price_data']['currency'] === 'usd'
            && $p['line_items'][0]['price_data']['unit_amount'] === 6000 && $p['payment_method_types'] === ['card']);
        $this->pagar(['automatico' => false])->assertStatus(422);
    }

    public function test_quien_no_puede_pagar(): void
    {
        $this->fingirStripe();
        $tecnico = $this->usuario('Tecnico');
        $this->actingAs($tecnico, 'sanctum')->postJson('/api/suscripcion/pagar', ['plan' => 'anual', 'automatico' => true, 'moneda' => 'MXN'])->assertForbidden();
        $this->actingAs($tecnico, 'sanctum')->postJson('/api/suscripcion/portal')->assertForbidden();

        $this->taller->update(['estado' => Taller::SUSPENDIDO]);
        $this->admin->refresh();
        $this->pagar()->assertForbidden();

        $this->taller->update(['estado' => Taller::PRUEBA]);
        $this->admin->refresh();
        config(['services.stripe.webhook_secret' => null]);
        $this->pagar()->assertForbidden();
        $this->getJson('/api/suscripcion')->assertOk()->assertJsonPath('en_linea', null);
        Http::assertNothingSent();
    }

    public function test_claves_de_prueba_en_produccion_solo_sirven_para_el_taller_indicado(): void
    {
        $this->fingirStripe();
        $this->app['env'] = 'production';
        $this->pagar()->assertForbidden();
        config(['services.stripe.taller_prueba' => (string) $this->taller->id]);
        $this->pagar()->assertOk();
    }

    public function test_si_stripe_falla_se_avisa_sin_detalles(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Invalid API Key']], 401)]);
        $r = $this->pagar()->assertStatus(502);
        $this->assertStringNotContainsString('API Key', $r->json('message'));
    }

    public function test_si_el_cliente_ya_no_existe_en_stripe_se_crea_otro(): void
    {
        $this->conCliente(['stripe_cliente' => 'cus_viejo']);
        $this->admin->refresh();
        Http::fake([
            '*/customers' => Http::response(['id' => 'cus_nuevo']),
            '*/checkout/sessions' => Http::sequence()
                ->push(['error' => ['param' => 'customer', 'message' => 'No such customer']], 400)
                ->push(['url' => 'https://checkout.stripe.com/pagar']),
        ]);
        $this->pagar()->assertOk();
        $this->assertSame('cus_nuevo', $this->taller->fresh()->stripe_cliente);
    }

    public function test_la_firma_falsa_o_vieja_se_rechaza(): void
    {
        $this->conCliente();
        $this->aviso('checkout.session.completed', $this->sesion(), secreto: 'otro')->assertStatus(400);
        $this->aviso('checkout.session.completed', $this->sesion(), hora: time() - 400)->assertStatus(400);
        $this->postJson('/api/stripe/webhook', [])->assertStatus(400);
        $this->assertFalse($this->taller->fresh()->vigente());
    }

    public function test_un_aviso_del_otro_modo_no_activa_nada(): void
    {
        $this->conCliente();
        $this->aviso('checkout.session.completed', $this->sesion(), real: true)->assertOk();
        config(['services.stripe.secret' => 'sk_live_x']);
        $this->aviso('checkout.session.completed', $this->sesion())->assertOk();
        $this->assertSame(0, SuscripcionPago::count());
    }

    public function test_el_pago_unico_activa_un_anio_y_no_se_abona_dos_veces(): void
    {
        $this->conCliente();
        $this->aviso('checkout.session.completed', $this->sesion())->assertOk();
        $this->aviso('checkout.session.completed', $this->sesion())->assertOk();
        $t = $this->taller->fresh();
        $this->assertTrue($t->vigente());
        $this->assertSame('2027-12-21', $t->pagado_hasta->toDateString());
        $this->assertDatabaseCount('suscripcion_pagos', 1);
        $this->actingAs($this->admin->fresh(), 'sanctum')->getJson('/api/suscripcion')->assertJsonPath('pagos.0.importe', 999);
    }

    public function test_oxxo_se_activa_hasta_que_llega_el_dinero(): void
    {
        $this->conCliente();
        $this->aviso('checkout.session.completed', $this->sesion(pago: 'unpaid'))->assertOk();
        $this->assertFalse($this->taller->fresh()->vigente());
        $this->aviso('checkout.session.async_payment_succeeded', $this->sesion())->assertOk();
        $this->assertTrue($this->taller->fresh()->vigente());
    }

    public function test_pagar_durante_la_prueba_no_pierde_los_dias(): void
    {
        $this->taller->update(['prueba_hasta' => '2026-12-30']);
        $this->conCliente();
        $this->aviso('checkout.session.completed', $this->sesion())->assertOk();
        $this->assertSame('2027-12-30', $this->taller->fresh()->pagado_hasta->toDateString());
    }

    public function test_el_cobro_automatico_renueva_y_nunca_vence_antes_del_siguiente_cobro(): void
    {
        $this->travelTo('2027-01-31 10:00:00');
        $this->conCliente();
        $this->aviso('invoice.paid', $this->factura('in_1', '2027-01-31', '2027-02-28'))->assertOk();
        $t = $this->taller->fresh();
        $this->assertSame('2027-03-03', $t->pagado_hasta->toDateString());
        $this->assertSame('sub_1', $t->stripe_suscripcion);

        $this->travelTo('2027-02-28 12:00:00');
        $this->aviso('invoice.paid', $this->factura('in_2', '2027-02-28', '2027-03-31'))->assertOk();
        $this->assertSame('2027-04-03', $this->taller->fresh()->pagado_hasta->toDateString());
        $this->assertSame(['mensual', 'mensual'], SuscripcionPago::pluck('plan')->all());

        // con el automático activo no se abre un segundo cobro
        $this->fingirStripe();
        $this->admin->refresh();
        $this->pagar()->assertStatus(422);
        $this->postJson('/api/suscripcion/portal')->assertOk()->assertJson(['url' => 'https://billing.stripe.com/portal']);
    }

    public function test_la_factura_con_el_formato_anterior_tambien_se_abona(): void
    {
        $this->conCliente();
        $f = $this->factura('in_1', '2026-12-21', '2027-12-21');
        unset($f['parent']);
        $this->aviso('invoice.paid', $f + ['subscription' => 'sub_1'])->assertOk();
        $this->assertSame('anual', SuscripcionPago::first()->plan);
        $this->assertSame('sub_1', $this->taller->fresh()->stripe_suscripcion);
    }

    public function test_cancelar_conserva_lo_pagado(): void
    {
        $this->conCliente(['stripe_suscripcion' => 'sub_1', 'stripe_estado' => 'active', 'estado' => Taller::ACTIVO, 'pagado_hasta' => '2027-01-24']);
        $s = ['id' => 'sub_1', 'customer' => 'cus_1', 'status' => 'past_due', 'cancel_at_period_end' => true];
        $this->aviso('customer.subscription.updated', $s)->assertOk();
        $this->actingAs($this->admin->fresh(), 'sanctum')->getJson('/api/suscripcion')
            ->assertJsonPath('en_linea.cobro_fallido', true)->assertJsonPath('en_linea.cancela', true)->assertJsonPath('en_linea.puede_pagar', false);

        $this->aviso('customer.subscription.deleted', ['status' => 'canceled'] + $s)->assertOk();
        $t = $this->taller->fresh();
        $this->assertNull($t->stripe_suscripcion);
        $this->assertTrue($t->vigente());
    }

    public function test_un_pago_no_levanta_la_suspension_ni_toca_a_otro_taller(): void
    {
        $this->conCliente(['estado' => Taller::SUSPENDIDO]);
        $otro = Taller::create(['nombre' => 'Taller B', 'estado' => Taller::PRUEBA, 'prueba_hasta' => '2026-12-10']);
        $this->aviso('checkout.session.completed', $this->sesion())->assertOk();
        $this->assertFalse($this->taller->fresh()->vigente());
        $this->assertNull($otro->fresh()->pagado_hasta);
        $this->aviso('checkout.session.completed', ['customer' => 'cus_ajeno'] + $this->sesion('cs_2'))->assertOk();
        $this->assertDatabaseCount('suscripcion_pagos', 1);
    }
}
