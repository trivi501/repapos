<?php

namespace Tests\Feature;

use App\Models\Existencia;
use App\Models\Pago;
use App\Models\Producto;
use App\Models\Taller;
use App\Models\User;
use App\Models\Venta;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Pago mixto en el punto de venta: parte en efectivo y parte con tarjeta o transferencia. */
class PagoMixtoTest extends TestCase
{
    use RefreshDatabase;

    private Producto $funda;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $taller = Taller::create(['nombre' => 'Taller A', 'estado' => Taller::CORTESIA]);
        Sanctum::actingAs(User::factory()->create(['taller_id' => $taller->id])->assignRole('Administrador'));
        $this->postJson('/api/cortes/abrir', ['fondo' => 500])->assertSuccessful();
        $id = $this->postJson('/api/inventario', ['nombre' => 'Funda iPhone 13', 'costo' => 100, 'precio' => 400, 'minimo' => 1, 'existencia_inicial' => 5])
            ->assertCreated()->json('producto.id');
        $this->funda = Producto::findOrFail($id);
    }

    private function cobrar(array $pagos, array $extra = [], int $piezas = 2)
    {
        return $this->postJson('/api/ventas', $extra + [
            'lineas' => [['producto_id' => $this->funda->id, 'cantidad' => $piezas, 'precio' => 400]],
            'metodo' => 'MIXTO', 'pagos' => $pagos,
        ]);
    }

    public function test_cobra_con_dos_formas_y_el_corte_cuenta_cada_una(): void
    {
        $r = $this->cobrar([['metodo' => 'EFECTIVO', 'monto' => 300], ['metodo' => 'TARJETA', 'monto' => 500]], ['recibido' => 500])
            ->assertCreated()->assertJsonPath('message', fn ($m) => str_contains($m, 'Cambio: $200.00'));
        $venta = Venta::findOrFail($r->json('venta.id'));

        $this->assertSame('MIXTO', $venta->metodo);
        $this->assertEquals(800, (float) $venta->pagado);
        $this->assertEquals(['EFECTIVO' => 300.0, 'TARJETA' => 500.0], Pago::where('venta_id', $venta->id)->pluck('monto', 'metodo')->map(fn ($m) => (float) $m)->all());
        $this->assertSame(3, Existencia::where('producto_id', $this->funda->id)->value('cantidad'));

        $corte = $this->getJson('/api/cortes?fecha='.today()->toDateString())->assertOk();
        $this->assertEquals(300, $corte->json('entradas'));
        $this->assertEquals(500, $corte->json('otros_metodos.TARJETA'));

        $this->getJson("/api/ventas/{$venta->id}")->assertOk()
            ->assertJsonPath('desglose.EFECTIVO', 300)->assertJsonPath('desglose.TARJETA', 500)->assertJsonPath('cambio', 200);

        $resumen = $this->getJson('/api/ventas')->assertOk()->json('resumen.metodos');
        $this->assertEquals(300, $resumen['EFECTIVO']);
        $this->assertEquals(500, $resumen['TARJETA']);
    }

    public function test_las_formas_tienen_que_sumar_el_total(): void
    {
        $this->cobrar([['metodo' => 'EFECTIVO', 'monto' => 300], ['metodo' => 'TARJETA', 'monto' => 400]])
            ->assertStatus(422)->assertJsonPath('message', 'Las formas de pago suman $700.00 y el total es $800.00.');
        $this->assertSame(0, Venta::count());
        $this->assertSame(5, Existencia::where('producto_id', $this->funda->id)->value('cantidad'));
    }

    public function test_pide_al_menos_dos_formas_y_efectivo_suficiente(): void
    {
        $this->cobrar([['metodo' => 'TARJETA', 'monto' => 800]])->assertStatus(422);
        $this->cobrar([['metodo' => 'EFECTIVO', 'monto' => 300], ['metodo' => 'TRANSFERENCIA', 'monto' => 500]], ['recibido' => 200])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'parte en efectivo'));
        $this->postJson('/api/ventas', ['lineas' => [['producto_id' => $this->funda->id, 'cantidad' => 1, 'precio' => 400]], 'metodo' => 'MIXTO'])
            ->assertStatus(422)->assertJsonValidationErrors('pagos');
        $this->assertSame(0, Venta::count());
    }

    public function test_al_cancelar_regresa_cada_forma(): void
    {
        $id = $this->cobrar([['metodo' => 'EFECTIVO', 'monto' => 300], ['metodo' => 'TARJETA', 'monto' => 500]])->assertCreated()->json('venta.id');
        $this->postJson("/api/ventas/{$id}/cancelar")->assertOk();

        $netos = Pago::where('venta_id', $id)->get()->groupBy('metodo')->map(fn ($g) => round((float) $g->sum('monto'), 2));
        $this->assertEquals(0, $netos['EFECTIVO']);
        $this->assertEquals(0, $netos['TARJETA']);
        $this->assertSame(5, Existencia::where('producto_id', $this->funda->id)->value('cantidad'));
    }

    public function test_cancelar_despues_de_una_devolucion_no_saca_de_mas(): void
    {
        $id = $this->cobrar([['metodo' => 'EFECTIVO', 'monto' => 300], ['metodo' => 'TARJETA', 'monto' => 500]])->assertCreated()->json('venta.id');
        $renglon = Venta::findOrFail($id)->detalles()->value('id');
        // regresa una funda: $400 en efectivo, más de lo que pagó en efectivo
        $this->postJson("/api/ventas/{$id}/devolver", ['piezas' => [$renglon => 1]])->assertOk();
        $this->postJson("/api/ventas/{$id}/cancelar")->assertOk();

        $this->assertEquals(0, round((float) Pago::where('venta_id', $id)->sum('monto'), 2));
        // los $400 que quedaban se regresan a la tarjeta
        $this->assertEquals(100, round((float) Pago::where('venta_id', $id)->where('metodo', 'TARJETA')->sum('monto'), 2));
    }

    public function test_el_ticket_por_whatsapp_dice_las_dos_formas(): void
    {
        $id = $this->cobrar([['metodo' => 'EFECTIVO', 'monto' => 300], ['metodo' => 'TARJETA', 'monto' => 500]], ['cliente_telefono' => '5512345678'])
            ->assertCreated()->json('venta.id');
        $enlace = urldecode($this->getJson("/api/ventas/{$id}")->json('whatsapp'));
        $this->assertStringContainsString('Efectivo $300.00 + Tarjeta $500.00', $enlace);
        $this->get("/api/ventas/{$id}/pdf")->assertOk();
    }
}
