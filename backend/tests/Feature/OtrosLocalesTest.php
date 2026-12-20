<?php

namespace Tests\Feature;

use App\Models\Movimiento;
use App\Models\Pago;
use App\Models\Producto;
use App\Models\Salida;
use App\Models\Taller;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaDetalle;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Venta de productos conseguidos en otro local, alta exprés al vender y costos solo para el dueño. */
class OtrosLocalesTest extends TestCase
{
    use RefreshDatabase;

    private Taller $taller;

    private User $dueno;

    private User $empleado;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->taller = Taller::create(['nombre' => 'Taller A', 'estado' => Taller::CORTESIA]);
        $this->dueno = $this->usuario($this->taller, 'Administrador');
        $this->empleado = $this->usuario($this->taller, 'Empleado');
        $this->como($this->dueno);
        $this->postJson('/api/cortes/abrir', ['fondo' => 1000]);
    }

    private function usuario(Taller $t, string $rol): User
    {
        return User::factory()->create(['taller_id' => $t->id])->assignRole($rol);
    }

    private function como(User $u): void
    {
        request()->attributes->remove('sucursal_id');
        Sanctum::actingAs($u);
    }

    private function vender(array $lineas, array $extra = []): Venta
    {
        return Venta::findOrFail($this->postJson('/api/ventas', $extra + ['lineas' => $lineas, 'metodo' => 'EFECTIVO'])
            ->assertCreated()->json('venta.id'));
    }

    private function externo(array $x = [], int $cantidad = 1, float $precio = 350): array
    {
        return ['cantidad' => $cantidad, 'precio' => $precio, 'externo' => $x + ['nombre' => 'Cargador 65W', 'local' => 'Celulares Lupita', 'costo' => 200]];
    }

    private function pendientes()
    {
        return $this->getJson('/api/ventas/otros-locales?pendientes=1')->assertOk();
    }

    public function test_vender_algo_de_otro_local_deja_la_deuda_y_la_ganancia(): void
    {
        $v = $this->vender([$this->externo(cantidad: 2)]);
        $this->assertEquals(700, (float) Pago::sum('monto'));
        $this->assertSame(0, Movimiento::count());      // no toca el inventario
        $this->assertSame(0, Producto::count());
        $this->getJson("/api/ventas/{$v->id}")->assertJsonPath('ganancia', 300)
            ->assertJsonPath('detalles.0.local_origen', 'Celulares Lupita')->assertJsonPath('detalles.0.local_pagado', false);

        $r = $this->pendientes();
        $this->assertEquals(400, $r->json('resumen.debe'));
        $this->assertEquals(300, $r->json('resumen.ganancia'));
        $this->getJson('/api/ventas/catalogo')->assertJsonPath('locales.0', 'Celulares Lupita');

        // se paga de la caja: sale el dinero y ya no se debe
        $ids = [$r->json('locales.0.productos.0.id')];
        $this->postJson('/api/ventas/otros-locales/liquidar', ['ids' => $ids, 'forma' => 'caja'])->assertOk();
        $this->assertEquals(400, (float) Salida::sole()->monto);
        $this->pendientes()->assertJsonCount(0, 'locales');
        $this->postJson('/api/ventas/otros-locales/liquidar', ['ids' => $ids, 'forma' => 'caja'])->assertUnprocessable();
        $this->assertSame(1, Salida::count());

        // si se borra esa salida, vuelve a quedar pendiente
        $this->postJson("/api/ventas/otros-locales/{$ids[0]}/deshacer")->assertUnprocessable();
        $this->deleteJson('/api/salidas/'.Salida::sole()->id)->assertNoContent();
        $this->assertEquals(400, $this->pendientes()->json('resumen.debe'));
    }

    public function test_se_puede_pagar_al_venderlo_o_por_otro_medio_y_deshacer(): void
    {
        $this->vender([$this->externo(['pagado' => 'caja'])]);
        $this->assertEquals(200, (float) Salida::sum('monto'));
        $this->vender([$this->externo(['pagado' => 'otro'])]);
        $this->assertEquals(200, (float) Salida::sum('monto'));
        $this->pendientes()->assertJsonCount(0, 'locales');

        $d = VentaDetalle::whereNull('salida_id')->sole();
        $this->postJson("/api/ventas/otros-locales/{$d->id}/deshacer")->assertOk();
        $this->assertEquals(200, $this->pendientes()->json('resumen.debe'));
    }

    public function test_devoluciones_y_cancelaciones_ajustan_lo_que_se_debe(): void
    {
        // sin pagar: al devolver una pieza se debe menos
        $v = $this->vender([$this->externo(cantidad: 2)]);
        $d = $v->detalles()->sole();
        $this->postJson("/api/ventas/{$v->id}/devolver", ['piezas' => [$d->id => 1]])->assertOk();
        $this->assertEquals(200, $this->pendientes()->json('resumen.debe'));

        // ya pagada y cancelada: el otro local debe regresar el dinero
        $this->postJson('/api/ventas/otros-locales/liquidar', ['ids' => [$d->id], 'forma' => 'otro'])->assertOk();
        $this->postJson("/api/ventas/{$v->id}/cancelar")->assertOk()
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'regresa las piezas al local'));
        $this->assertEquals(-200, $this->pendientes()->json('resumen.debe'));
        $this->postJson('/api/ventas/otros-locales/liquidar', ['ids' => [$d->id], 'forma' => 'caja'])->assertUnprocessable();
        $this->postJson('/api/ventas/otros-locales/liquidar', ['ids' => [$d->id], 'forma' => 'otro'])->assertOk();
        $this->pendientes()->assertJsonCount(0, 'locales');
    }

    public function test_el_descuento_baja_la_ganancia_y_se_paga_un_local_a_la_vez(): void
    {
        $this->vender([$this->externo(), $this->externo(['local' => 'Otro'])], ['descuento' => 100]);
        $r = $this->pendientes();
        $this->assertEquals(200, $r->json('resumen.ganancia'));   // 700 - 100 - 400
        $ids = VentaDetalle::pluck('id')->all();
        $this->postJson('/api/ventas/otros-locales/liquidar', ['ids' => $ids, 'forma' => 'otro'])->assertUnprocessable();
    }

    public function test_alta_expres_vende_y_queda_por_completar(): void
    {
        $this->como($this->empleado);
        $linea = ['cantidad' => 1, 'precio' => 150, 'express' => ['nombre' => 'Funda iPhone 15', 'piezas' => 4]];
        $this->vender([$linea]);
        $p = Producto::sole();
        $this->assertTrue($p->por_completar);
        $this->assertSame(3, $p->existencia->cantidad);
        $this->assertSame(['ENTRADA', 'VENTA'], Movimiento::orderBy('id')->pluck('tipo')->all());

        // no se duplica ni se puede vender más de lo que se dijo que hay
        $this->postJson('/api/ventas', ['lineas' => [$linea], 'metodo' => 'EFECTIVO'])->assertUnprocessable();
        $this->postJson('/api/ventas', ['lineas' => [['cantidad' => 5, 'precio' => 1, 'express' => ['nombre' => 'X', 'piezas' => 2]]], 'metodo' => 'EFECTIVO'])->assertUnprocessable();
        $this->assertSame(1, Producto::count());

        // si el empleado lo edita sigue pendiente; al ponerle costo el dueño, la venta ya calcula su ganancia
        $datos = ['nombre' => 'Funda iPhone 15', 'precio' => 150, 'minimo' => 1, 'costo' => 60];
        $this->putJson("/api/inventario/{$p->id}", $datos)->assertOk()->assertJsonMissingPath('producto.costo');
        $this->assertTrue($p->refresh()->por_completar);
        $this->assertEquals(0, (float) $p->costo);
        $this->como($this->dueno);
        $this->getJson('/api/inventario?por_completar=1')->assertJsonPath('por_completar', 1)->assertJsonCount(1, 'productos');
        $this->putJson("/api/inventario/{$p->id}", $datos)->assertOk();
        $this->assertFalse($p->refresh()->por_completar);
        $this->assertEquals(90, $this->getJson('/api/ventas')->json('resumen.ganancia'));
    }

    public function test_producto_en_cero_que_estaba_en_bodega_se_puede_vender(): void
    {
        $id = $this->postJson('/api/inventario', ['nombre' => 'Mica', 'costo' => 10, 'precio' => 50, 'minimo' => 0, 'existencia_inicial' => 1])->json('producto.id');
        $linea = ['producto_id' => $id, 'cantidad' => 3, 'precio' => 50];
        $this->postJson('/api/ventas', ['lineas' => [$linea], 'metodo' => 'EFECTIVO'])->assertUnprocessable();
        $this->vender([$linea + ['bodega' => true]]);
        $this->assertSame(0, Producto::find($id)->existencia->cantidad);
        $this->assertSame(2, Movimiento::where('tipo', 'ENTRADA')->sole()->cantidad);
    }

    public function test_renglones_mal_capturados_no_venden_nada(): void
    {
        $base = ['cantidad' => 1, 'precio' => 10];
        foreach ([$base, $base + ['externo' => ['nombre' => 'X', 'costo' => 5]], $base + ['externo' => ['nombre' => 'X', 'local' => 'Y']],
            $this->externo() + ['express' => ['nombre' => 'Z']]] as $l) {
            $this->postJson('/api/ventas', ['lineas' => [$l], 'metodo' => 'EFECTIVO'])->assertUnprocessable();
        }
        $this->assertSame(0, Venta::count());
    }

    public function test_el_empleado_no_ve_ganancias_ni_costos(): void
    {
        $p = $this->postJson('/api/inventario', ['nombre' => 'Mica', 'costo' => 10, 'precio' => 50, 'minimo' => 5, 'existencia_inicial' => 3])->json('producto.id');
        $v = $this->vender([['producto_id' => $p, 'cantidad' => 1, 'precio' => 50], $this->externo()]);
        $this->getJson('/api/ventas')->assertJsonPath('resumen.ganancia', 190)->assertJsonPath('ventas.0.ganancia', 190);
        $this->getJson('/api/inventario')->assertJsonPath('valor', 20);

        $this->como($this->empleado);
        $this->getJson('/api/ventas')->assertOk()->assertJsonMissingPath('resumen.ganancia')->assertJsonMissingPath('ventas.0.ganancia')->assertJsonMissingPath('ventas.0.detalles.0.costo');
        $this->getJson("/api/ventas/{$v->id}")->assertOk()->assertJsonMissingPath('ganancia')->assertJsonMissingPath('detalles.0.costo');
        $this->getJson("/api/ventas/{$v->id}/ticket")->assertOk()->assertJsonMissingPath('venta.detalles.1.local_origen');
        $this->getJson('/api/inventario')->assertOk()->assertJsonMissingPath('valor')->assertJsonMissingPath('productos.0.costo');
        $this->getJson("/api/inventario/{$p}")->assertOk()->assertJsonMissingPath('costo');
        $this->getJson("/api/inventario/{$p}/kardex")->assertOk()->assertJsonMissingPath('producto.costo');
        $this->getJson('/api/inventario-resurtir')->assertOk()->assertJsonMissingPath('costo_estimado')->assertJsonMissingPath('productos.0.costo');
        $this->pendientes()->assertJsonMissingPath('resumen.ganancia')->assertJsonMissingPath('locales.0.productos.0.ganancia');
    }

    public function test_otro_taller_no_ve_ni_paga_lo_de_este(): void
    {
        $this->vender([$this->externo()]);
        $id = VentaDetalle::sole()->id;
        $this->como($this->usuario(Taller::create(['nombre' => 'B', 'estado' => Taller::CORTESIA]), 'Administrador'));
        $this->pendientes()->assertJsonCount(0, 'locales');
        $this->getJson('/api/ventas/catalogo')->assertJsonCount(0, 'locales');
        $this->postJson('/api/ventas/otros-locales/liquidar', ['ids' => [$id], 'forma' => 'otro'])->assertUnprocessable();
        $this->postJson("/api/ventas/otros-locales/{$id}/deshacer")->assertNotFound();
        $this->como($this->usuario($this->taller, 'Tecnico'));
        $this->getJson('/api/ventas/otros-locales')->assertForbidden();
    }

    public function test_cada_usuario_elige_que_pantalla_ve_primero(): void
    {
        $this->putJson('/api/perfil/pantalla-inicial', ['pantalla' => 'ventas/nueva'])->assertOk()->assertJsonPath('user.pantalla_inicial', 'ventas/nueva');
        $this->getJson('/api/me')->assertJsonPath('pantalla_inicial', 'ventas/nueva');
        $this->putJson('/api/perfil/pantalla-inicial', ['pantalla' => 'https://otro.sitio'])->assertStatus(422);
        $this->putJson('/api/perfil/pantalla-inicial', ['pantalla' => null])->assertOk()->assertJsonPath('user.pantalla_inicial', null);
    }

    public function test_el_catalogo_distingue_caja_cerrada_de_caja_de_otro_dia(): void
    {
        // setUp ya la dejó abierta hoy
        $this->getJson('/api/ventas/catalogo')->assertJsonPath('sin_caja', null)->assertJsonPath('caja_por_cerrar', false);
        $this->travel(1)->days();
        $this->assertNotNull($this->getJson('/api/ventas/catalogo')->assertJsonPath('caja_por_cerrar', true)->json('sin_caja'));
        $this->postJson('/api/cortes/cerrar', ['contado' => 1000])->assertOk();
        $this->getJson('/api/ventas/catalogo')->assertJsonPath('caja_por_cerrar', false);
        $this->postJson('/api/cortes/abrir', ['fondo' => 0])->assertOk();
        $this->getJson('/api/ventas/catalogo')->assertJsonPath('sin_caja', null);
    }
}
