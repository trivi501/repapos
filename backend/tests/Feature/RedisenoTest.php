<?php

namespace Tests\Feature;

use App\Models\Taller;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Buscador general de la barra de arriba y los 5 diseños de PDF. */
class RedisenoTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol = 'Administrador', ?Taller $t = null): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $t ??= Taller::create(['nombre' => 'Checkpoint', 'estado' => Taller::CORTESIA]);
        $u = User::factory()->create(['taller_id' => $t->id]);
        $u->assignRole($rol);
        Sanctum::actingAs($u);

        return $u;
    }

    private function orden(): array
    {
        return $this->postJson('/api/ordenes', [
            'cliente_nuevo' => ['nombre' => 'Carlos Ruiz', 'telefono' => '5512345678'],
            'equipo_nuevo' => ['tipo' => 'celular', 'marca' => 'Apple', 'modelo' => 'iPhone 13', 'imei' => '356789123456789'],
            'falla_reportada' => 'Pantalla rota',
            'costo_estimado' => 1000,
        ])->assertCreated()->json();
    }

    public function test_el_buscador_encuentra_por_folio_cliente_e_imei(): void
    {
        $this->usuario();
        $o = $this->orden();

        $this->getJson('/api/buscar?q='.$o['folio'])->assertOk()->assertJsonPath('reparaciones.0.id', $o['id']);
        $this->getJson('/api/buscar?q=carlos')->assertOk()
            ->assertJsonPath('reparaciones.0.id', $o['id'])
            ->assertJsonPath('clientes.0.titulo', 'Carlos Ruiz');
        $this->getJson('/api/buscar?q=456789')->assertOk()->assertJsonPath('reparaciones.0.id', $o['id']);
        // muy corto o sin coincidencias: listas vacías
        $this->getJson('/api/buscar?q=c')->assertOk()->assertJsonCount(0, 'reparaciones');
        $this->getJson('/api/buscar?q=zzzz')->assertOk()->assertJsonCount(0, 'reparaciones')->assertJsonCount(0, 'clientes');
    }

    public function test_el_buscador_no_cruza_talleres(): void
    {
        $this->usuario();
        $this->orden();

        $otro = Taller::create(['nombre' => 'Otro', 'estado' => Taller::CORTESIA]);
        $u = User::factory()->create(['taller_id' => $otro->id]);
        $u->assignRole('Administrador');
        Sanctum::actingAs($u);

        $this->getJson('/api/buscar?q=carlos')->assertOk()->assertJsonCount(0, 'reparaciones')->assertJsonCount(0, 'clientes');
    }

    public function test_los_cinco_disenos_de_pdf_salen(): void
    {
        $this->usuario();
        $o = $this->orden();
        $c = $this->postJson('/api/consolas', ['cliente' => 'Luis', 'servicio' => 'Limpieza'])->assertCreated()->json('recepcion.id');

        foreach (['moderno', 'etiqueta', 'tinta', 'doble', 'clasico'] as $d) {
            foreach (['carta', 'ticket80'] as $papel) {
                $this->putJson('/api/personalizacion', ['documentos' => ['orden' => ['diseno' => $d, 'papel' => $papel]]])->assertOk();
                $this->getJson('/api/personalizacion')->assertJsonPath('documentos.orden.diseno', $d);
                $this->get("/api/ordenes/{$o['id']}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
            }
            $this->putJson('/api/personalizacion', ['documentos' => ['consola' => ['diseno' => $d]]])->assertOk();
            $this->get("/api/consolas/{$c}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        }

        // un diseño que no existe: el de fábrica
        $this->putJson('/api/personalizacion', ['documentos' => ['orden' => ['diseno' => 'neon']]])->assertOk();
        $this->getJson('/api/personalizacion')->assertJsonPath('documentos.orden.diseno', 'moderno');
    }
}
