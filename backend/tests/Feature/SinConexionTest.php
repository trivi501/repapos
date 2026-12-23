<?php

namespace Tests\Feature;

use App\Models\AperturaCaja;
use App\Models\Bitacora;
use App\Models\Cliente;
use App\Models\Corte;
use App\Models\Existencia;
use App\Models\OrdenReparacion;
use App\Models\Pago;
use App\Models\Sucursal;
use App\Models\Taller;
use App\Models\Telefono;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonInterface;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * App de Android sin internet: reintentar no duplica, la copia local respeta permisos y taller,
 * y lo capturado sin conexión entra a la caja que le toca.
 */
class SinConexionTest extends TestCase
{
    use RefreshDatabase;

    private Taller $taller;

    private User $admin;

    private int $sucursal;

    private int $producto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(12, 0));
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->taller = Taller::create(['nombre' => 'Taller A', 'estado' => Taller::CORTESIA]);
        $this->admin = $this->usuario($this->taller, 'Administrador');
        $this->como($this->admin);
        $this->sucursal = Sucursal::withoutGlobalScopes()->where('taller_id', $this->taller->id)->value('id');
        $this->producto = $this->postJson('/api/inventario', ['nombre' => 'Mica G54', 'costo' => 20, 'precio' => 100, 'minimo' => 1, 'existencia_inicial' => 5])
            ->assertCreated()->json('producto.id');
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

    /** Lo que manda la app al subir algo capturado sin internet. */
    private function subir(string $ruta, array $datos, ?string $clave = null, ?CarbonInterface $hora = null, array $base = [], ?string $folio = null): TestResponse
    {
        return $this->postJson('/api/'.$ruta, $datos, array_filter([
            'X-Operacion' => $clave ?? (string) Str::uuid(),
            'X-Capturado' => ($hora ?? now()->subMinutes(10))->toIso8601String(),
            'X-Base' => $base ? rawurlencode(json_encode($base)) : null,
            'X-Folio-Provisional' => $folio,
        ]));
    }

    private function venta(int $piezas = 1, string $metodo = 'EFECTIVO'): array
    {
        return ['lineas' => [['producto_id' => $this->producto, 'cantidad' => $piezas, 'precio' => 100]], 'metodo' => $metodo];
    }

    private function hay(): int
    {
        return (int) Existencia::withoutGlobalScopes()->where('producto_id', $this->producto)->value('cantidad');
    }

    private function orden(float $costo = 500): int
    {
        return $this->postJson('/api/ordenes', [
            'cliente_nuevo' => ['nombre' => 'Ana', 'telefono' => '5512345678'],
            'equipo_nuevo' => ['tipo' => 'celular', 'marca' => 'Motorola', 'modelo' => 'G54'],
            'falla_reportada' => 'No prende', 'costo_estimado' => $costo, 'costo_refaccion' => 150,
            'bloqueo_tipo' => 'pin', 'bloqueo_valor' => '9182',
        ])->assertCreated()->json('id');
    }

    private function telefono(float $total = 300): int
    {
        return $this->postJson('/api/telefonos', ['locatario' => 'Local 8', 'prioridad' => 'MEDIA', 'fecha_recibido' => today()->toDateString(),
            'modelo' => 'A15', 'pin' => '7755', 'total' => $total, 'costo' => 80, 'pagado' => 0, 'resultado' => 'EN TALLER'])->assertCreated()->json('telefono.id');
    }

    // ------------------------------------------------------------------ no duplicar

    public function test_reintentar_una_venta_no_la_repite(): void
    {
        $this->postJson('/api/cortes/abrir', ['fondo' => 0])->assertOk();
        $clave = (string) Str::uuid();
        $uno = $this->subir('ventas', $this->venta(2), $clave)->assertCreated();
        $dos = $this->subir('ventas', $this->venta(2), $clave)->assertCreated()->assertHeader('X-Operacion-Repetida');
        $this->assertSame($uno->json('venta.id'), $dos->json('venta.id'));
        $this->assertSame(1, Venta::count());
        $this->assertSame(1, Pago::count());
        $this->assertSame(3, $this->hay());
        // con otra clave sí es otra venta
        $this->subir('ventas', $this->venta(1))->assertCreated();
        $this->assertSame(2, Venta::count());
    }

    public function test_reintentar_abonos_altas_y_fotos_no_los_repite(): void
    {
        Storage::fake('public');
        $orden = $this->orden();
        $tel = $this->telefono();
        foreach (["ordenes/$orden/accion", "telefonos/$tel/accion"] as $ruta) {
            $clave = (string) Str::uuid();
            foreach ([1, 2, 3] as $i) {
                $this->subir($ruta, ['accion' => 'abono', 'monto' => 50], $clave)->assertOk();
            }
        }
        $this->assertEquals(50, OrdenReparacion::find($orden)->pagado);
        $this->assertEquals(50, Telefono::find($tel)->pagado);
        $this->assertSame(2, Pago::count());

        $clave = (string) Str::uuid();
        $a = $this->subir('clientes', ['nombre' => 'Beto', 'telefono' => '5511112222'], $clave)->assertCreated();
        $b = $this->subir('clientes', ['nombre' => 'Beto', 'telefono' => '5511112222'], $clave)->assertCreated();
        $this->assertSame($a->json('id'), $b->json('id'));

        $clave = (string) Str::uuid();
        foreach ([1, 2] as $i) {
            $this->post('/api/fotos', ['archivo' => UploadedFile::fake()->image('a.jpg'), 'categoria' => 'antes', 'orden_id' => $orden],
                ['X-Operacion' => $clave, 'Accept' => 'application/json'])->assertCreated();
        }
        $this->assertSame(1, OrdenReparacion::find($orden)->fotos()->count());
    }

    public function test_lo_rechazado_no_gasta_la_clave_y_la_clave_es_de_cada_usuario(): void
    {
        $clave = (string) Str::uuid();
        $this->subir('clientes', ['nombre' => 'Sin teléfono'], $clave)->assertUnprocessable();
        $this->assertDatabaseCount('operaciones_app', 0);
        $this->subir('clientes', ['nombre' => 'Con teléfono', 'telefono' => '5511112222'], $clave)->assertCreated();
        // la misma clave en otra operación no contesta lo de la primera
        $this->subir('ventas', $this->venta(), $clave)->assertStatus(409);
        // otro taller con la misma clave: hace lo suyo, no ve la respuesta ajena
        $otro = Taller::create(['nombre' => 'Taller B', 'estado' => Taller::CORTESIA]);
        $this->como($this->usuario($otro, 'Administrador'));
        $this->subir('clientes', ['nombre' => 'De B', 'telefono' => '5533334444'], $clave)->assertCreated()->assertJsonPath('nombre', 'De B');
        $this->subir('clientes', ['nombre' => 'X', 'telefono' => '5533334444'], 'no-es-clave')->assertUnprocessable();
        // la respuesta guardada va cifrada
        $this->assertStringNotContainsString('5533334444', (string) \DB::table('operaciones_app')->latest('id')->value('respuesta'));
    }

    // ------------------------------------------------------------------ permisos y separación

    public function test_al_subir_se_vuelven_a_revisar_permisos_y_taller(): void
    {
        $orden = $this->orden();
        $this->como($this->usuario($this->taller, 'Tecnico'));
        $this->subir('ventas', $this->venta())->assertForbidden();

        $otro = Taller::create(['nombre' => 'Taller B', 'estado' => Taller::CORTESIA]);
        $this->como($this->usuario($otro, 'Administrador'));
        $this->subir("ordenes/$orden/accion", ['accion' => 'abono', 'monto' => 10])->assertNotFound();
        $this->postJson('/api/cortes/abrir', ['fondo' => 0])->assertOk();
        $this->subir('ventas', $this->venta())->assertNotFound();
        $this->assertSame(5, $this->hay());
    }

    public function test_la_copia_solo_trae_lo_del_taller_y_nunca_pin_ni_patron(): void
    {
        $orden = $this->orden();
        $this->telefono();
        $equipo = OrdenReparacion::find($orden)->equipo;
        $equipo->update(['patron_desbloqueo' => '1-5-9-3']);

        foreach (['clientes', 'equipos', 'ordenes', 'telefonos', 'ventas', 'consolas'] as $r) {
            $texto = $this->getJson("/api/copia/$r")->assertOk()->getContent();
            foreach (['9182', '7755', '1-5-9-3', 'bloqueo_valor', 'bloqueo_pin', 'patron_desbloqueo', '"pin":'] as $secreto) {
                $this->assertStringNotContainsString($secreto, $texto, "$r trae $secreto");
            }
        }
        $this->getJson('/api/copia/ordenes')->assertJsonPath('data.0.id', $orden)->assertJsonPath('ids', [$orden])
            ->assertJsonPath('data.0.costo_refaccion', '150.00')->assertJsonPath('data.0.cliente.nombre', 'Ana');

        $otro = Taller::create(['nombre' => 'Taller B', 'estado' => Taller::CORTESIA]);
        $this->como($this->usuario($otro, 'Administrador'));
        foreach (['clientes', 'equipos', 'ordenes', 'telefonos', 'ventas', 'consolas'] as $r) {
            $this->getJson("/api/copia/$r")->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('ids', []);
        }
    }

    public function test_la_copia_respeta_la_sucursal_y_los_permisos(): void
    {
        $this->orden();
        $otra = $this->postJson('/api/sucursales', ['nombre' => 'Norte'])->assertCreated()->json('sucursal.id');
        $deNorte = $this->usuario($this->taller, 'Recepcionista');
        $deNorte->update(['sucursal_id' => $otra]);
        $this->como($deNorte);
        // aunque pida la otra sucursal, se queda en la suya
        $this->getJson('/api/copia/ordenes', [Sucursal::CABECERA => $this->sucursal])->assertOk()->assertJsonCount(0, 'data');

        $tecnico = $this->usuario($this->taller, 'Tecnico');
        $this->como($tecnico);
        $this->getJson('/api/copia/ventas')->assertForbidden();
    }

    public function test_sin_permiso_de_costos_la_copia_no_trae_costos_ni_ganancias(): void
    {
        $this->orden();
        $this->telefono();
        $this->postJson('/api/cortes/abrir', ['fondo' => 0])->assertOk();
        $this->postJson('/api/ventas', $this->venta())->assertCreated();
        $this->getJson('/api/copia/ventas')->assertJsonPath('data.0.ganancia', 80);

        $this->como($this->usuario($this->taller, 'Gerente'));
        foreach (['ordenes', 'telefonos', 'ventas'] as $r) {
            $texto = $this->getJson("/api/copia/$r")->assertOk()->assertJsonCount(1, 'data')->getContent();
            foreach (['"ganancia"', '"costo"', '"gasto"', 'costo_refaccion', 'costo_unitario', 'costo_mano'] as $c) {
                $this->assertStringNotContainsString($c, $texto, "$r trae $c");
            }
        }
    }

    public function test_la_copia_siguiente_solo_trae_lo_que_cambio_y_dice_que_se_borro(): void
    {
        $a = $this->orden();
        $b = $this->orden();
        $c = Cliente::create(['nombre' => 'Se borra', 'telefono' => '5500000000', 'telefono2' => '']);
        $this->travel(1)->hours();
        $desde = urlencode($this->getJson('/api/copia/ordenes')->json('hora'));
        $this->travel(10)->minutes();
        $this->getJson("/api/copia/ordenes?desde=$desde")->assertJsonCount(0, 'data')->assertJsonPath('ids', [$a, $b]);
        $this->postJson("/api/ordenes/$b/accion", ['accion' => 'abono', 'monto' => 20])->assertOk();
        $this->getJson("/api/copia/ordenes?desde=$desde")->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $b)->assertJsonPath('data.0.pagado', '20.00');
        $c->delete();
        $this->assertNotContains($c->id, $this->getJson("/api/copia/clientes?desde=$desde")->assertOk()->json('ids'));
    }

    // ------------------------------------------------------------------ existencias, caja y choques

    public function test_vender_de_mas_sin_conexion_deja_negativo_y_avisa(): void
    {
        $this->postJson('/api/cortes/abrir', ['fondo' => 0])->assertOk();
        $this->postJson('/api/ventas', $this->venta(9))->assertUnprocessable();   // con internet no se puede
        $this->subir('ventas', $this->venta(7), hora: now(), folio: 'SC-K7-0001')->assertCreated()->assertJsonPath('avisos.0', fn ($m) => str_contains($m, '-2'));
        $this->assertSame(-2, $this->hay());
        $v = Venta::first();
        $this->assertSame('SC-K7-0001', $v->folio_provisional);
        $this->assertSame(1, $v->folio);
        $this->assertSame(1, Bitacora::where('tipo', 'sin_conexion')->count());
    }

    public function test_el_cobro_espera_a_que_haya_caja(): void
    {
        $this->postJson('/api/cortes/abrir', ['fondo' => 0])->assertOk();
        $hecha = now()->addMinutes(5);
        $this->travel(30)->minutes();
        $this->postJson('/api/cortes/cerrar', ['contado' => 0])->assertOk();
        $corte = Corte::first();
        $orden = $this->orden();

        $clave = (string) Str::uuid();
        $this->subir('ventas', $this->venta(), $clave, $hecha)->assertStatus(423)->assertJsonPath('esperar', 'caja');
        $this->subir("ordenes/$orden/accion", ['accion' => 'abono', 'monto' => 50], hora: $hecha)->assertStatus(423);
        $this->assertSame(0, Pago::count());
        $this->assertSame(5, $this->hay());

        $this->travel(30)->minutes();
        $this->postJson('/api/cortes/abrir', ['fondo' => 0])->assertOk();
        $this->travel(1)->minutes();
        $this->subir('ventas', $this->venta(), $clave, $hecha)->assertCreated();
        $pago = Pago::first();
        // entra al turno nuevo, con su hora real a la vista; el corte hecho no cambia
        $this->assertTrue($pago->fecha->gte(AperturaCaja::latest('id')->first()->abierta_at));
        $this->assertStringContainsString('hecho sin conexión '.$hecha->format('d/m/Y H:i'), $pago->descripcion);
        $this->assertTrue($pago->sin_conexion_at->equalTo($hecha->startOfSecond()));
        $this->assertEquals($corte->entradas, $corte->fresh()->entradas);
        $this->assertTrue(Venta::first()->created_at->gte($corte->fin()));
    }

    public function test_si_el_turno_sigue_abierto_el_cobro_entra_a_su_hora(): void
    {
        $this->postJson('/api/cortes/abrir', ['fondo' => 0])->assertOk();
        $hecha = now()->addMinutes(5);
        // sube al día siguiente y nadie ha cerrado la caja de ayer
        $this->travel(20)->hours();
        $this->subir('ventas', $this->venta(), hora: $hecha)->assertCreated();
        $this->assertTrue(Pago::first()->fecha->equalTo($hecha->startOfSecond()));
        // al hacer ese corte, el dinero cuenta ahí
        $this->postJson('/api/cortes/cerrar', ['contado' => 100])->assertOk();
        $this->assertEquals(100, Corte::first()->entradas);
    }

    public function test_un_taller_que_no_usa_caja_si_recibe_abonos_sin_conexion(): void
    {
        $orden = $this->orden();
        $this->subir("ordenes/$orden/accion", ['accion' => 'abono', 'monto' => 50])->assertOk();
        $this->subir('ventas', $this->venta())->assertStatus(423);
    }

    public function test_los_abonos_se_suman_y_avisa_si_se_cobro_de_mas(): void
    {
        $orden = $this->orden(100);
        $this->postJson("/api/ordenes/$orden/accion", ['accion' => 'abono', 'monto' => 80])->assertOk()->assertJsonMissingPath('avisos');
        $this->subir("ordenes/$orden/accion", ['accion' => 'abono', 'monto' => 100])->assertOk()->assertJsonPath('avisos.0', fn ($m) => str_contains($m, 'de más'));
        $this->assertEquals(180, OrdenReparacion::find($orden)->pagado);

        $this->postJson('/api/cortes/abrir', ['fondo' => 0])->assertOk();
        \App\Models\Locatario::create(['nombre' => 'Local 1']);
        $v = $this->postJson('/api/ventas', $this->venta(1, 'CRÉDITO') + ['tipo' => 'LOCATARIO', 'locatario' => 'Local 1'])->assertCreated()->json('venta.id');
        $this->postJson("/api/ventas/$v/abonar", ['monto' => 100, 'metodo' => 'EFECTIVO'])->assertOk();
        $this->postJson("/api/ventas/$v/abonar", ['monto' => 100, 'metodo' => 'EFECTIVO'])->assertUnprocessable();
        $this->subir("ventas/$v/abonar", ['monto' => 100, 'metodo' => 'EFECTIVO'])->assertOk()->assertJsonCount(1, 'avisos');
        $this->assertEquals(200, Venta::find($v)->pagado);
    }

    public function test_si_dos_cambian_el_mismo_estatus_gana_el_del_servidor(): void
    {
        $orden = $this->orden();
        $this->postJson("/api/ordenes/$orden/accion", ['accion' => 'estatus', 'estado' => 'reparado'])->assertOk();
        $this->subir("ordenes/$orden/accion", ['accion' => 'estatus', 'estado' => 'diagnostico'], base: ['estado' => 'recibido'])
            ->assertStatus(409)->assertJsonPath('choque', true)->assertJsonPath('message', fn ($m) => str_contains($m, 'LISTO') && str_contains($m, 'DIAGNÓSTICO'));
        $this->assertSame('reparado', OrdenReparacion::find($orden)->estado);
        // los dos pusieron lo mismo: no hay choque
        $this->subir("ordenes/$orden/accion", ['accion' => 'estatus', 'estado' => 'reparado'], base: ['estado' => 'recibido'])->assertOk();
        // y si nadie lo movió, se aplica
        $this->subir("ordenes/$orden/accion", ['accion' => 'entregar'], base: ['entregado' => false])->assertOk();
        $this->assertTrue(OrdenReparacion::find($orden)->entregado);
    }

    public function test_los_botones_de_locatarios_no_se_invierten_al_subir(): void
    {
        $tel = $this->telefono();
        // otra persona ya lo marcó listo y entregado; el mismo botón desde la tablet no debe quitarlo
        $this->postJson("/api/telefonos/$tel/accion", ['accion' => 'listo'])->assertOk();
        $this->postJson("/api/telefonos/$tel/accion", ['accion' => 'entregado'])->assertOk();
        $this->subir("telefonos/$tel/accion", ['accion' => 'listo'], base: ['resultado' => 'EN TALLER'])->assertOk();
        $this->subir("telefonos/$tel/accion", ['accion' => 'entregado'], base: ['entregado' => false])->assertOk();
        $t = Telefono::find($tel);
        $this->assertSame('LISTO', $t->resultado);
        $this->assertTrue($t->entregado);
        $this->subir("telefonos/$tel/accion", ['accion' => 'noquedo', 'motivo' => 'Placa'], base: ['resultado' => 'EN TALLER'])->assertStatus(409);
    }

    public function test_el_folio_provisional_se_guarda_y_se_puede_buscar(): void
    {
        $hecha = now()->subHours(3);
        $id = $this->subir('ordenes', [
            'cliente_nuevo' => ['nombre' => 'Luis', 'telefono' => '5512345678'],
            'equipo_nuevo' => ['tipo' => 'celular', 'marca' => 'Samsung', 'modelo' => 'A15'], 'falla_reportada' => 'Pantalla',
        ], hora: $hecha, folio: 'SC-K7-0002')->assertCreated()->assertJsonPath('folio', 1)->json('id');
        $this->assertTrue(OrdenReparacion::find($id)->fecha_recepcion->equalTo($hecha->startOfSecond()));
        $this->getJson('/api/ordenes?q=SC-K7-0002')->assertJsonPath('data.0.id', $id);
        $this->getJson('/api/buscar?q=SC-K7-0002')->assertJsonPath('reparaciones.0.id', $id);
        // con internet no se marca nada, aunque manden la cabecera del folio
        $otra = $this->postJson('/api/clientes', ['nombre' => 'Normal', 'telefono' => '5512340000'], ['X-Folio-Provisional' => 'SC-X'])->assertCreated();
        $this->assertNull(OrdenReparacion::where('cliente_id', $otra->json('id'))->first());
    }
}
