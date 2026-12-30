<?php

namespace Tests\Feature;

use App\Models\Movimiento;
use App\Models\Pago;
use App\Models\Producto;
use App\Models\Taller;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaDetalle;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Producto común en la venta, productos guardados sin costo y códigos que no se repiten. */
class ProductoComunYCodigoTest extends TestCase
{
    use RefreshDatabase;

    private Taller $taller;

    private User $dueno;

    private User $gerente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->taller = Taller::create(['nombre' => 'Taller A', 'estado' => Taller::CORTESIA]);
        $this->dueno = User::factory()->create(['taller_id' => $this->taller->id])->assignRole('Administrador');
        $this->gerente = User::factory()->create(['taller_id' => $this->taller->id])->assignRole('Gerente');
        $this->como($this->dueno);
        $this->postJson('/api/cortes/abrir', ['fondo' => 0]);
    }

    private function como(User $u): void
    {
        request()->attributes->remove('sucursal_id');
        Sanctum::actingAs($u);
    }

    private function producto(array $x = []): array
    {
        return $x + ['nombre' => 'Memoria 32GB', 'codigo' => 'ABC123', 'precio' => 150, 'minimo' => 0];
    }

    public function test_producto_comun_entra_a_la_caja_y_no_al_inventario(): void
    {
        $this->como($this->gerente);
        $id = $this->postJson('/api/ventas', ['metodo' => 'EFECTIVO', 'lineas' => [
            ['cantidad' => 1, 'precio' => 100, 'comun' => ['nombre' => ' Recarga Telcel ', 'costo' => 95]],
            ['cantidad' => 2, 'precio' => 10, 'comun' => ['nombre' => 'Bolsa']],
        ]])->assertCreated()->json('venta.id');

        $this->assertEquals(120, Venta::find($id)->total);
        $this->assertEquals(120, Pago::where('venta_id', $id)->sum('monto'));
        $this->assertSame(0, Producto::count());
        $this->assertSame(0, Movimiento::count());
        $this->getJson("/api/ventas/{$id}")->assertJsonPath('detalles.0.nombre', 'Recarga Telcel')->assertJsonMissingPath('detalles.0.costo');
        $this->como($this->dueno);
        $this->getJson("/api/ventas/{$id}")->assertJsonPath('ganancia', 25);

        $d = VentaDetalle::where('venta_id', $id)->where('nombre', 'Bolsa')->first();
        $this->postJson("/api/ventas/{$id}/devolver", ['piezas' => [$d->id => 1]])->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'el inventario no cambia'));
        $this->postJson("/api/ventas/{$id}/cancelar")->assertOk();
        $this->assertEquals(0, Pago::where('venta_id', $id)->sum('monto'));
    }

    public function test_producto_comun_necesita_nombre_y_no_se_mezcla(): void
    {
        $this->postJson('/api/ventas', ['metodo' => 'EFECTIVO', 'lineas' => [['cantidad' => 1, 'precio' => 5, 'comun' => ['costo' => 1]]]])->assertUnprocessable();
        $this->postJson('/api/ventas', ['metodo' => 'EFECTIVO', 'lineas' => [['cantidad' => 1, 'precio' => 5, 'comun' => ['nombre' => 'X'],
            'externo' => ['nombre' => 'X', 'local' => 'Y', 'costo' => 1]]]])->assertUnprocessable();
    }

    public function test_la_gerente_guarda_sin_costo_y_el_dueno_lo_completa(): void
    {
        $this->como($this->gerente);
        $id = $this->postJson('/api/inventario', $this->producto(['existencia_inicial' => 5]))->assertCreated()->assertJsonMissingPath('producto.costo')->json('producto.id');
        $this->assertTrue(Producto::find($id)->por_completar);
        // la app anterior obliga a poner costo y manda 0
        $otro = $this->postJson('/api/inventario', $this->producto(['codigo' => 'Z9', 'costo' => 0]))->assertCreated()->json('producto.id');
        $this->assertTrue(Producto::find($otro)->por_completar);
        $this->postJson('/api/ventas', ['metodo' => 'EFECTIVO', 'lineas' => [['producto_id' => $id, 'cantidad' => 1, 'precio' => 150]]])->assertCreated();
        // la gerente edita el precio: sigue pendiente
        $this->putJson("/api/inventario/{$id}", $this->producto(['precio' => 160, 'costo' => 1]))->assertOk();
        $this->assertTrue(Producto::find($id)->por_completar);

        $this->como($this->dueno);
        $this->putJson("/api/inventario/{$id}", $this->producto(['costo' => null]))->assertOk();
        $this->assertTrue(Producto::find($id)->por_completar);
        $this->putJson("/api/inventario/{$id}", $this->producto(['costo' => 80]))->assertOk();
        $this->assertFalse(Producto::find($id)->por_completar);
        $this->assertEquals(80, VentaDetalle::where('producto_id', $id)->value('costo'));
        // dejarlo vacío después no borra el costo
        $this->putJson("/api/inventario/{$id}", $this->producto())->assertOk();
        $this->assertEquals(80, Producto::find($id)->costo);
    }

    public function test_no_deja_repetir_el_codigo_de_barras(): void
    {
        $id = $this->postJson('/api/inventario', $this->producto(['costo' => 10]))->assertCreated()->json('producto.id');
        $this->postJson('/api/inventario', $this->producto(['nombre' => 'Memoria 64GB', 'codigo' => ' abc123 ', 'costo' => 10]))
            ->assertJsonValidationErrors('codigo')->assertJsonPath('errors.codigo.0', fn ($m) => str_contains($m, 'Memoria 32GB'));
        $this->getJson('/api/inventario-codigo?codigo=abc123')->assertJsonPath('producto.id', $id);
        $this->getJson("/api/inventario-codigo?codigo=ABC123&menos={$id}")->assertJsonPath('producto', null);
        $this->getJson('/api/inventario-codigo?codigo=')->assertJsonPath('producto', null);
        // sin código sí puede haber varios
        $dos = $this->postJson('/api/inventario', $this->producto(['nombre' => 'Uno', 'codigo' => '', 'costo' => 1]))->assertCreated()->json('producto.id');
        $this->postJson('/api/inventario', $this->producto(['nombre' => 'Dos', 'codigo' => '', 'costo' => 1]))->assertCreated();
        $this->putJson("/api/inventario/{$dos}", $this->producto(['costo' => 1]))->assertJsonValidationErrors('codigo');
        $this->putJson("/api/inventario/{$id}", $this->producto(['costo' => 11]))->assertOk();
        // los que ya estaban repetidos se pueden editar y corregir
        Producto::whereKey($dos)->update(['codigo' => 'ABC123']);
        $this->putJson("/api/inventario/{$dos}", $this->producto(['nombre' => 'Uno', 'costo' => 2]))->assertOk();
        $this->putJson("/api/inventario/{$dos}", $this->producto(['nombre' => 'Uno', 'codigo' => 'NUEVO', 'costo' => 2]))->assertOk();
        // otro taller sí puede usar el mismo
        $b = Taller::create(['nombre' => 'Taller B', 'estado' => Taller::CORTESIA]);
        $this->como(User::factory()->create(['taller_id' => $b->id])->assignRole('Administrador'));
        $this->postJson('/api/inventario', $this->producto(['costo' => 10]))->assertCreated();
    }
}
