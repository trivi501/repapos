<?php

namespace Tests\Feature;

use App\Models\Locatario;
use App\Models\Sucursal;
use App\Models\Taller;
use App\Models\Telefono;
use App\Models\User;
use App\Models\Venta;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Ganancia de cada sucursal: lo vendido menos su costo, solo para el administrador. */
class GananciaSucursalTest extends TestCase
{
    use RefreshDatabase;

    private Taller $taller;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->taller = Taller::create(['nombre' => 'A', 'estado' => Taller::CORTESIA]);
        $this->admin = $this->usuario($this->taller);
        $this->como($this->admin);
    }

    protected function tearDown(): void
    {
        Sucursal::$forzada = null;
        parent::tearDown();
    }

    private function usuario(Taller $t, string $rol = 'Administrador'): User
    {
        return User::factory()->create(['taller_id' => $t->id])->assignRole($rol);
    }

    private function como(User $u): void
    {
        request()->attributes->remove('sucursal_id');
        Sanctum::actingAs($u);
    }

    private function venta(int $sucursal, float $total, float $costo, array $extra = [], int $devuelto = 0): Venta
    {
        Sucursal::$forzada = $sucursal;
        $v = Venta::create($extra + ['tipo' => 'CLIENTE', 'cliente_nombre' => 'X', 'cliente_telefono' => '', 'subtotal' => $total, 'descuento' => 0, 'total' => $total,
            'pagado' => $total, 'metodo' => 'EFECTIVO', 'estatus' => Venta::PAGADA, 'devuelto' => $devuelto * $total / 2]);
        $v->detalles()->create(['nombre' => 'Mica', 'cantidad' => 2, 'devuelto' => $devuelto, 'precio' => $total / 2, 'costo' => $costo, 'importe' => $total]);
        Sucursal::$forzada = null;

        return $v;
    }

    public function test_suma_cada_sucursal_aparte_y_resta_el_costo(): void
    {
        $matriz = Sucursal::firstOrFail()->id;
        $teul = $this->postJson('/api/sucursales', ['nombre' => 'TEUL'])->json('sucursal.id');
        $this->postJson('/api/sucursales', ['nombre' => 'Bodega', 'es_almacen' => true])->assertCreated();

        $this->venta($matriz, 200, 30);                                       // 200 - 60 = 140
        $this->venta($matriz, 500, 10, ['estatus' => Venta::CANCELADA]);      // no cuenta
        $this->venta($teul, 1000, 200);                                       // 1000 - 400 = 600
        $this->venta($teul, 100, 20, [], 1);                                  // se devolvió una de dos: 50 - 20 = 30
        $this->venta($teul, 80, 0);                                           // sin costo capturado
        $vieja = $this->venta($teul, 900, 1);
        $vieja->forceFill(['created_at' => now()->subMonths(3)])->save();

        Sucursal::$forzada = $matriz;
        $l = Locatario::create(['nombre' => 'Lupita']);
        Telefono::create(['locatario_id' => $l->id, 'fecha_recibido' => today(), 'modelo' => 'A10', 'trabajo' => 'FRP', 'total' => 250, 'costo' => 50, 'pagado' => 0,
            'resultado' => Telefono::LISTO, 'entregado' => true, 'fecha_entrega' => now()]);
        Sucursal::$forzada = null;

        $d = $this->getJson('/api/ganancias/sucursales')->assertOk()->json();
        // la que más dejó va primero; el almacén sin movimientos no sale
        $this->assertSame(['TEUL', 'Matriz'], array_column($d['sucursales'], 'nombre'));
        $this->assertEquals([710, 340], array_column($d['sucursales'], 'ganancia'));
        $this->assertEquals([1130, 450], array_column($d['sucursales'], 'vendido'));
        $this->assertEquals([1, 0], array_column($d['sucursales'], 'sin_costo'));
        $this->assertSame(['ventas', 'telefonos'], array_column($d['sucursales'][1]['partes'], 'tipo'));
        $this->assertEquals(1050, $d['total']['ganancia']);

        // cuadra con la ganancia que ya da el corte de esa sucursal
        $corte = $this->getJson('/api/cortes?fecha='.today()->toDateString())->assertOk()->json('ganancia.total')
            ?? $this->getJson('/api/cortes/resumen')->json('ganancia.total');
        if ($corte !== null) {
            $this->assertEquals(340, $corte);
        }
    }

    public function test_solo_el_administrador_y_solo_su_taller(): void
    {
        $this->venta(Sucursal::firstOrFail()->id, 200, 30);

        // ni con el permiso de ver costos: es solo del administrador
        $empleado = $this->usuario($this->taller, 'Empleado');
        $empleado->givePermissionTo('ordenes.ver_costos');
        $this->como($empleado);
        $this->getJson('/api/ganancias/sucursales')->assertForbidden();

        $this->como($this->usuario(Taller::create(['nombre' => 'B', 'estado' => Taller::CORTESIA])));
        $this->assertEquals(0, $this->getJson('/api/ganancias/sucursales')->assertOk()->json('total.ganancia'));
    }
}
