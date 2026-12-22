<?php

namespace Tests\Feature;

use App\Models\Existencia;
use App\Models\Movimiento;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\Taller;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Almacén (sucursal que guarda piezas pero no vende) y "¿dónde hay?": si en la sucursal no hay una pieza,
 * se ve en qué otras sucursales y almacenes sí, y se trae con un traspaso.
 */
class AlmacenTest extends TestCase
{
    use RefreshDatabase;

    private Taller $taller;

    private User $admin;

    private int $centro;

    private int $almacen;

    private Producto $pantalla;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->taller = Taller::create(['nombre' => 'Taller A', 'estado' => Taller::CORTESIA]);
        $this->admin = $this->usuario($this->taller, 'Administrador');
        $this->como($this->admin);
        $this->centro = Sucursal::withoutGlobalScopes()->where('taller_id', $this->taller->id)->value('id');
        $this->almacen = $this->postJson('/api/sucursales', ['nombre' => 'Almacén', 'es_almacen' => true])
            ->assertCreated()->assertJsonPath('sucursal.es_almacen', true)->json('sucursal.id');

        // 10 pantallas en el centro; se mandan todas al almacén
        $id = $this->postJson('/api/inventario', ['nombre' => 'Pantalla Moto G54', 'costo' => 300, 'precio' => 700, 'minimo' => 1, 'existencia_inicial' => 10])
            ->assertCreated()->json('producto.id');
        $this->pantalla = Producto::findOrFail($id);
        $this->postJson("/api/inventario/{$id}/movimiento", ['tipo' => 'traspaso', 'piezas' => 10, 'destino' => $this->almacen])->assertOk();
    }

    private function usuario(Taller $t, string $rol): User
    {
        return User::factory()->create(['taller_id' => $t->id])->assignRole($rol);
    }

    /** Trabaja como ese usuario, en la sucursal indicada (o la que le toca por defecto). */
    private function como(User $u, ?int $sucursal = null): void
    {
        request()->attributes->remove('sucursal_id');
        Sanctum::actingAs($u);
        $this->defaultHeaders = $sucursal ? [Sucursal::CABECERA => $sucursal] : [];
    }

    private function hay(int $sucursal): int
    {
        return (int) Existencia::withoutGlobalScopes()->where('producto_id', $this->pantalla->id)->where('sucursal_id', $sucursal)->value('cantidad');
    }

    public function test_en_el_almacen_no_se_vende_ni_se_abre_caja(): void
    {
        $this->como($this->admin, $this->almacen);
        $this->postJson('/api/cortes/abrir', ['fondo' => 100])->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'almacén'));
        $this->getJson('/api/ventas/catalogo')->assertOk()->assertJsonPath('sin_caja', fn ($m) => str_contains($m, 'almacén'));
        $this->postJson('/api/ventas', ['lineas' => [['producto_id' => $this->pantalla->id, 'cantidad' => 1, 'precio' => 700]], 'metodo' => 'EFECTIVO'])
            ->assertUnprocessable();
        // pero sí guarda existencias: entradas y ajustes
        $this->postJson("/api/inventario/{$this->pantalla->id}/movimiento", ['tipo' => 'entrada', 'piezas' => 2])->assertOk();
        $this->assertSame(12, $this->hay($this->almacen));

        // en el centro se sigue vendiendo
        $this->como($this->admin, $this->centro);
        $this->postJson('/api/cortes/abrir', ['fondo' => 100])->assertSuccessful();
    }

    public function test_siempre_queda_una_sucursal_de_venta_y_la_de_venta_va_primero(): void
    {
        $this->putJson("/api/sucursales/{$this->centro}", ['nombre' => 'Centro', 'es_almacen' => true])
            ->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'sucursal de venta'));
        $this->deleteJson("/api/sucursales/{$this->centro}")->assertUnprocessable();

        // con otra de venta, la primera ya puede ser almacén; sin elegir sucursal se entra a la de venta
        $plaza = $this->postJson('/api/sucursales', ['nombre' => 'Plaza'])->assertCreated()->json('sucursal.id');
        $this->putJson("/api/sucursales/{$this->centro}", ['nombre' => 'Centro', 'es_almacen' => true])->assertOk();
        $this->como($this->admin);
        $this->assertSame($plaza, $this->getJson('/api/me')->assertOk()->json('sucursales.0.id'));
        $this->getJson('/api/ventas/catalogo')->assertOk()->assertJsonPath('sin_caja', fn ($m) => ! str_contains((string) $m, 'almacén'));
    }

    public function test_si_aqui_no_hay_muestra_donde_si_y_se_trae(): void
    {
        $plaza = $this->postJson('/api/sucursales', ['nombre' => 'Plaza'])->assertCreated()->json('sucursal.id');
        $this->como($this->admin, $this->almacen);
        $this->postJson("/api/inventario/{$this->pantalla->id}/movimiento", ['tipo' => 'traspaso', 'piezas' => 2, 'destino' => $plaza])->assertOk();

        $this->como($this->admin, $this->centro);
        $fila = collect($this->getJson('/api/inventario')->assertOk()->json('productos'))->firstWhere('id', $this->pantalla->id);
        $this->assertSame(0, $fila['hay']);
        $this->assertSame(10, $fila['en_otras']);
        $this->assertSame(10, collect($this->getJson('/api/ventas/catalogo')->json('productos'))->firstWhere('id', $this->pantalla->id)['en_otras']);
        $this->assertSame(10, $this->getJson('/api/ordenes-refacciones/productos?q=G54')->assertOk()->json('0.en_otras'));

        // el que más tiene primero; la sucursal actual no sale
        $this->getJson("/api/inventario/{$this->pantalla->id}/donde-hay")->assertOk()
            ->assertJsonPath('lugares', [
                ['id' => $this->almacen, 'nombre' => 'Almacén', 'es_almacen' => true, 'hay' => 8],
                ['id' => $plaza, 'nombre' => 'Plaza', 'es_almacen' => false, 'hay' => 2],
            ]);

        $this->postJson("/api/inventario/{$this->pantalla->id}/traer", ['origen' => $this->almacen, 'piezas' => 3])
            ->assertOk()->assertJsonPath('hay', 3);
        $this->assertSame(3, $this->hay($this->centro));
        $this->assertSame(5, $this->hay($this->almacen));
        // queda en el kárdex de las dos como traspaso
        $centro = Sucursal::withoutGlobalScopes()->find($this->centro)->nombre;
        $ultimos = Movimiento::withoutGlobalScopes()->where('producto_id', $this->pantalla->id)->where('tipo', Movimiento::TRASPASO)
            ->latest('id')->take(2)->get(['sucursal_id', 'cantidad', 'nota']);
        $this->assertEqualsCanonicalizing([
            [$this->almacen, -3, "A {$centro}."], [$this->centro, 3, 'De Almacén.'],
        ], $ultimos->map(fn ($m) => [$m->sucursal_id, $m->cantidad, $m->nota])->all());

        $this->postJson("/api/inventario/{$this->pantalla->id}/traer", ['origen' => $plaza, 'piezas' => 5])
            ->assertUnprocessable()->assertJsonPath('message', 'Solo hay 2 pieza(s) de Pantalla Moto G54 en Plaza.');
        $this->postJson("/api/inventario/{$this->pantalla->id}/traer", ['origen' => $this->centro, 'piezas' => 1])->assertUnprocessable();
    }

    public function test_cada_taller_solo_ve_y_trae_lo_suyo_y_se_respetan_permisos(): void
    {
        $otro = Taller::create(['nombre' => 'Taller B', 'estado' => Taller::CORTESIA]);
        $adminB = $this->usuario($otro, 'Administrador');
        $this->como($adminB);
        $this->getJson("/api/inventario/{$this->pantalla->id}/donde-hay")->assertNotFound();
        $this->postJson("/api/inventario/{$this->pantalla->id}/traer", ['origen' => $this->almacen, 'piezas' => 1])->assertNotFound();

        // un producto de B no puede traer piezas de un almacén de A
        $idB = $this->postJson('/api/inventario', ['nombre' => 'Mica', 'costo' => 10, 'precio' => 50, 'minimo' => 0])->assertCreated()->json('producto.id');
        $this->postJson("/api/inventario/{$idB}/traer", ['origen' => $this->almacen, 'piezas' => 1])->assertUnprocessable();
        $this->assertSame(10, $this->hay($this->almacen));

        // el técnico ve dónde hay, pero traer piezas es de quien hace movimientos de inventario
        $tecnico = $this->usuario($this->taller, 'Tecnico');
        $this->como($tecnico, $this->centro);
        $this->getJson("/api/inventario/{$this->pantalla->id}/donde-hay")->assertOk()->assertJsonPath('lugares.0.hay', 10);
        $this->postJson("/api/inventario/{$this->pantalla->id}/traer", ['origen' => $this->almacen, 'piezas' => 1])->assertForbidden();
        $this->assertSame(10, $this->hay($this->almacen));
    }
}
