<?php

namespace Tests\Feature;

use App\Models\RecepcionConsola;
use App\Models\Taller;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Recepción de consolas: nota en PDF con firma y mensaje para el WhatsApp del cliente. */
class RecepcionConsolaTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol = 'Administrador', string $taller = 'Checkpoint'): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $t = Taller::create(['nombre' => $taller, 'estado' => Taller::CORTESIA]);
        $u = User::factory()->create(['taller_id' => $t->id, 'name' => 'Ana']);
        $u->assignRole($rol);
        Sanctum::actingAs($u);

        return $u;
    }

    private function datos(array $extra = []): array
    {
        return $extra + [
            'cliente' => 'Luis Pérez', 'telefono' => '2281234567', 'servicio' => 'Limpieza y cambio de pasta térmica',
            'modelo_color' => 'PS5 blanco', 'serie' => '0012AB34', 'monto' => 650, 'anticipo' => 200,
            'entrega_con' => "Control\nCable HDMI", 'observaciones' => 'Rayón en la tapa', 'fecha_entrega' => '2026-12-12', 'garantia' => '30 días',
        ];
    }

    public function test_recibir_consola_genera_folio_pdf_y_whatsapp(): void
    {
        $this->usuario();

        $r = $this->postJson('/api/consolas', $this->datos())->assertCreated()
            ->assertJsonPath('recepcion.folio', 1)
            ->assertJsonPath('recepcion.recibio', 'Ana')
            ->assertJsonPath('recepcion.resta', 450);
        $this->postJson('/api/consolas', $this->datos(['cliente' => 'Otra']))->assertJsonPath('recepcion.folio', 2);

        // el enlace de WhatsApp va al cliente (con lada) y trae la nota y el enlace al PDF
        $wa = $r->json('recepcion.whatsapp');
        $this->assertStringStartsWith('https://wa.me/522281234567?text=', $wa);
        $texto = rawurldecode(substr($wa, strpos($wa, '=') + 1));
        $this->assertStringContainsString('*Folio:* 0001', $texto);
        $this->assertStringContainsString("*Consola:* PS5 blanco\n*No. de serie:* 0012AB34", $texto);
        $this->assertStringContainsString('*Se entrega con:* Control, Cable HDMI', $texto);
        $this->assertStringContainsString('*Resta:* $450.00', $texto);
        $this->assertStringContainsString($r->json('recepcion.pdf_publico'), $texto);

        // PDF dentro del sistema y el público (el que abre el cliente sin sesión)
        $id = $r->json('recepcion.id');
        $this->get("/api/consolas/{$id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $token = RecepcionConsola::withoutGlobalScopes()->findOrFail($id)->token;
        auth()->forgetGuards();
        $this->app['auth']->forgetGuards();
        $this->get("/api/consola/{$token}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get('/api/consola/no-existe/pdf')->assertNotFound();
    }

    public function test_el_cliente_firma_de_enterado_la_consola(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->usuario();
        $r = $this->postJson('/api/consolas', $this->datos())->assertCreated();
        $id = $r->json('recepcion.id');
        $token = RecepcionConsola::withoutGlobalScopes()->findOrFail($id)->token;
        $this->assertStringEndsWith("/firmar/consola/{$token}", $r->json('recepcion.firma'));
        $this->assertStringContainsString(rawurlencode('Firma de enterado aquí'), $r->json('recepcion.whatsapp'));
        $this->assertStringContainsString(rawurlencode('firma de enterado tu nota de recepción folio 0001'), $r->json('recepcion.whatsapp_firma'));

        $p = $this->getJson("/api/publico/firma/consola/{$token}")->assertOk()
            ->assertJsonPath('titulo', 'Recepción de consola')->assertJsonPath('folio', '0001');
        $this->assertContains(['Se entrega con', 'Control, Cable HDMI'], $p->json('filas'));

        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
        $this->postJson("/api/publico/firma/consola/{$token}", ['firma' => $png, 'nombre' => 'Luis', 'acepto' => true])->assertOk();
        $c = $this->getJson("/api/consolas/{$id}")->assertOk();
        $this->assertNotNull($c->json('firmado_at'));
        $this->assertStringStartsWith('data:image/png;base64,', $c->json('firma_imagen'));
        $this->assertStringNotContainsString(rawurlencode('Firma de enterado aquí'), $c->json('whatsapp'));
        $this->get("/api/consolas/{$id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->deleteJson("/api/consolas/{$id}/firma")->assertOk();
        $this->assertNull($this->getJson("/api/consolas/{$id}")->json('firmado_at'));
    }

    public function test_entregar_buscar_y_validar(): void
    {
        $this->usuario();
        $id = $this->postJson('/api/consolas', $this->datos())->json('recepcion.id');
        $this->postJson('/api/consolas', $this->datos(['cliente' => 'María', 'serie' => 'XYZ']));

        $this->postJson('/api/consolas', $this->datos(['anticipo' => 900]))->assertJsonValidationErrors('anticipo');
        $this->postJson('/api/consolas', ['cliente' => ''])->assertJsonValidationErrors(['cliente', 'servicio']);

        $this->postJson("/api/consolas/{$id}/entregar", ['entregada' => true, 'garantia' => '60 días'])->assertOk()
            ->assertJsonPath('recepcion.entrego', 'Ana')->assertJsonPath('recepcion.garantia', '60 días');
        $this->getJson('/api/consolas?estado=pendientes')->assertJsonCount(1, 'data')->assertJsonPath('data.0.cliente', 'María');
        $this->getJson('/api/consolas?estado=entregadas')->assertJsonCount(1, 'data');
        $this->getJson('/api/consolas?q=xyz')->assertJsonCount(1, 'data');
        $this->getJson('/api/consolas?q=0001')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);

        $this->putJson('/api/consolas-pie', ['pie' => '/CheckpointXalapa'])->assertOk();
        $this->getJson('/api/consolas')->assertJsonPath('pie', '/CheckpointXalapa');
    }

    public function test_cada_taller_ve_solo_sus_consolas_y_el_modulo_se_puede_apagar(): void
    {
        $this->usuario();
        $id = $this->postJson('/api/consolas', $this->datos())->json('recepcion.id');

        $this->usuario('Administrador', 'Otro taller');
        $this->getJson('/api/consolas')->assertJsonCount(0, 'data');
        $this->getJson("/api/consolas/{$id}")->assertNotFound();
        // el folio empieza en 1 en cada taller
        $this->postJson('/api/consolas', $this->datos())->assertJsonPath('recepcion.folio', 1);

        $this->putJson('/api/modulos', ['activos' => ['reparaciones']])->assertOk();
        $this->getJson('/api/consolas')->assertForbidden();
    }
}
