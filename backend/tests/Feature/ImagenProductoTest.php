<?php

namespace Tests\Feature;

use App\Models\Producto;
use App\Models\Taller;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** La imagen de cada producto: se pone, se cambia, se quita y se ve en inventario y al vender. */
class ImagenProductoTest extends TestCase
{
    use RefreshDatabase;

    private Taller $taller;

    private int $id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('public');
        $this->taller = Taller::create(['nombre' => 'Taller A', 'estado' => Taller::CORTESIA]);
        $this->entrar($this->taller);
        $this->id = $this->postJson('/api/inventario', ['nombre' => 'Funda', 'costo' => 10, 'precio' => 40, 'minimo' => 0])->assertCreated()
            ->assertJsonPath('producto.imagen_url', null)->json('producto.id');
    }

    private function entrar(Taller $t): User
    {
        $u = User::factory()->create(['taller_id' => $t->id])->assignRole('Administrador');
        Sanctum::actingAs($u);

        return $u;
    }

    private function subir(?UploadedFile $f = null)
    {
        return $this->post("/api/inventario/{$this->id}/imagen", ['archivo' => $f ?? UploadedFile::fake()->image('a.jpg', 50, 50)], ['Accept' => 'application/json']);
    }

    private function ruta(): ?string
    {
        return Producto::withoutGlobalScopes()->find($this->id)?->imagen;
    }

    public function test_se_pone_y_se_ve_en_inventario_ficha_y_venta(): void
    {
        $url = $this->subir()->assertOk()->json('imagen_url');
        $this->assertNotEmpty($url);
        Storage::disk('public')->assertExists($this->ruta());

        $this->getJson('/api/inventario')->assertJsonPath('productos.0.imagen_url', $url)->assertJsonMissingPath('productos.0.imagen');
        $this->getJson("/api/inventario/{$this->id}")->assertJsonPath('imagen_url', $url);
        $this->getJson("/api/inventario/{$this->id}/kardex")->assertJsonPath('producto.imagen_url', $url);
        $this->getJson('/api/ventas/catalogo')->assertJsonPath('productos.0.imagen_url', $url);
        // editar los datos no la quita
        $this->putJson("/api/inventario/{$this->id}", ['nombre' => 'Funda 2', 'costo' => 10, 'precio' => 40, 'minimo' => 0])->assertOk()->assertJsonPath('producto.imagen_url', $url);
    }

    public function test_al_cambiarla_quitarla_o_borrar_el_producto_no_quedan_archivos(): void
    {
        $this->subir();
        $primera = $this->ruta();
        $this->subir()->assertOk();
        Storage::disk('public')->assertMissing($primera);
        $segunda = $this->ruta();
        Storage::disk('public')->assertExists($segunda);

        $this->deleteJson("/api/inventario/{$this->id}/imagen")->assertOk()->assertJsonPath('imagen_url', null);
        Storage::disk('public')->assertMissing($segunda);

        $this->subir();
        $this->deleteJson("/api/inventario/{$this->id}")->assertNoContent();
        $this->assertSame([], Storage::disk('public')->allFiles('productos'));
    }

    public function test_solo_imagenes(): void
    {
        $this->subir(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'))->assertStatus(422);
        $this->subir(UploadedFile::fake()->create('a.svg', 10, 'image/svg+xml'))->assertStatus(422);
        $this->assertNull($this->ruta());
    }

    public function test_otro_taller_o_sin_permiso_no_puede(): void
    {
        $this->subir();
        $antes = $this->ruta();

        $this->entrar(Taller::create(['nombre' => 'Taller B', 'estado' => Taller::CORTESIA]));
        $this->subir()->assertNotFound();
        $this->deleteJson("/api/inventario/{$this->id}/imagen")->assertNotFound();

        $solo = User::factory()->create(['taller_id' => $this->taller->id]);
        Sanctum::actingAs($solo);
        $this->subir()->assertForbidden();
        // quien solo da de alta no cambia la que ya tiene
        $solo->givePermissionTo('inventario.crear');
        $this->subir()->assertForbidden();
        $this->deleteJson("/api/inventario/{$this->id}/imagen")->assertForbidden();
        $this->assertSame($antes, $this->ruta());
    }
}
