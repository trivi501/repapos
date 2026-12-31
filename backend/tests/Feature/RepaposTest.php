<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Corte;
use App\Models\Credito;
use App\Models\Equipo;
use App\Models\Locatario;
use App\Models\OrdenReparacion;
use App\Models\Pago;
use App\Models\PlantillaServicio;
use App\Models\Producto;
use App\Models\Salida;
use App\Models\Sucursal;
use App\Models\Taller;
use App\Models\Telefono;
use App\Models\User;
use App\Models\Venta;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\WhatsappMensaje;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RepaposTest extends TestCase
{
    use RefreshDatabase;

    private Taller $tallerA;

    private Taller $tallerB;

    private User $adminA;

    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->tallerA = Taller::create(['nombre' => 'Taller A', 'estado' => Taller::CORTESIA]);
        $this->tallerB = Taller::create(['nombre' => 'Taller B', 'estado' => Taller::CORTESIA]);
        $this->adminA = $this->usuario($this->tallerA, 'Administrador');
        $this->adminB = $this->usuario($this->tallerB, 'Administrador');
    }

    private function usuario(Taller $t, string $rol): User
    {
        $u = User::factory()->create(['taller_id' => $t->id]);
        $u->assignRole($rol);

        return $u;
    }

    private function comoTaller(User $u): void
    {
        // cada "petición" del test debe volver a calcular la sucursal
        request()->attributes->remove('sucursal_id');
        Sanctum::actingAs($u);
    }

    private function telefonoDe(User $u, array $datos = []): Telefono
    {
        $this->comoTaller($u);
        $r = $this->postJson('/api/telefonos', $datos + [
            'locatario' => 'Don Pepe', 'prioridad' => 'MEDIA', 'fecha_recibido' => '2026-11-01', 'modelo' => 'MOTO G60',
            'trabajo' => 'PANTALLA', 'total' => 500, 'pagado' => 100, 'resultado' => 'EN TALLER',
        ])->assertCreated();

        return Telefono::withoutGlobalScopes()->findOrFail($r->json('telefono.id'));
    }

    private function productoDe(User $u, int $hay = 10, float $precio = 100, ?float $mayoreo = 80, float $costo = 60): Producto
    {
        $this->comoTaller($u);
        $r = $this->postJson('/api/inventario', [
            'nombre' => 'Mica', 'categoria' => 'Micas', 'costo' => $costo, 'precio' => $precio, 'precio_locatario' => $mayoreo,
            'minimo' => 1, 'existencia_inicial' => $hay,
        ])->assertCreated();

        return Producto::withoutGlobalScopes()->findOrFail($r->json('producto.id'));
    }

    // ---------------------------------------------------------------- aislamiento entre talleres

    public function test_un_taller_no_ve_ni_abre_los_datos_de_otro(): void
    {
        $telefono = $this->telefonoDe($this->adminA);
        $producto = $this->productoDe($this->adminA);
        $this->comoTaller($this->adminA);
        $cliente = $this->postJson('/api/clientes', ['nombre' => 'Ana', 'telefono' => '5512345678'])->assertCreated();
        $orden = $this->postJson('/api/ordenes', [
            'cliente_id' => $cliente->json('id'),
            'equipo_nuevo' => ['tipo' => 'celular', 'marca' => 'Apple', 'modelo' => 'iPhone 13'],
            'falla_reportada' => 'Pantalla',
        ])->assertCreated();

        $this->comoTaller($this->adminB);
        $this->getJson('/api/telefonos')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/clientes')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/ordenes')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/inventario')->assertOk()->assertJsonCount(0, 'productos');
        $this->getJson("/api/telefonos/{$telefono->id}")->assertNotFound();
        $this->getJson("/api/clientes/{$cliente->json('id')}")->assertNotFound();
        $this->getJson("/api/ordenes/{$orden->json('id')}")->assertNotFound();
        $this->getJson("/api/inventario/{$producto->id}")->assertNotFound();
        $this->putJson("/api/telefonos/{$telefono->id}", [])->assertNotFound();
        $this->deleteJson("/api/telefonos/{$telefono->id}")->assertNotFound();
        $this->postJson("/api/telefonos/{$telefono->id}/accion", ['accion' => 'listo'])->assertNotFound();
    }

    public function test_no_se_puede_apuntar_a_datos_de_otro_taller_al_crear(): void
    {
        $this->comoTaller($this->adminA);
        $cliente = $this->postJson('/api/clientes', ['nombre' => 'Ana', 'telefono' => '5512345678'])->assertCreated();
        $sucursalA = Sucursal::withoutGlobalScopes()->where('taller_id', $this->tallerA->id)->first();

        $this->comoTaller($this->adminB);
        $this->postJson('/api/equipos', ['cliente_id' => $cliente->json('id'), 'tipo' => 'celular', 'marca' => 'X', 'modelo' => 'Y'])->assertUnprocessable();
        $this->postJson('/api/ordenes', [
            'cliente_id' => $cliente->json('id'),
            'equipo_nuevo' => ['tipo' => 'celular', 'marca' => 'X', 'modelo' => 'Y'],
            'falla_reportada' => 'Z',
        ])->assertUnprocessable()->assertJsonValidationErrors('cliente_id');
        $this->postJson('/api/usuarios', [
            'name' => 'Espía', 'email' => 'espia@test.mx', 'password' => 'password123', 'sucursal_id' => $sucursalA->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('sucursal_id');
    }

    public function test_el_administrador_solo_ve_y_modifica_usuarios_de_su_taller(): void
    {
        $this->comoTaller($this->adminB);
        $this->getJson('/api/usuarios')->assertOk()->assertJsonPath('total', 1);
        $this->putJson("/api/usuarios/{$this->adminA->id}", ['name' => 'Hackeado', 'email' => 'x@test.mx'])->assertNotFound();
        $this->deleteJson("/api/usuarios/{$this->adminA->id}")->assertNotFound();
        $this->assertNotSame('Hackeado', $this->adminA->fresh()->name);
    }

    public function test_cambiar_de_sucursal_separa_los_datos_y_no_se_puede_elegir_una_ajena(): void
    {
        $this->comoTaller($this->adminA);
        $matriz = Sucursal::where('taller_id', $this->tallerA->id)->first();
        $otra = $this->postJson('/api/sucursales', ['nombre' => 'Plaza'])->assertCreated()->json('sucursal.id');
        $ajena = Sucursal::withoutGlobalScopes()->where('taller_id', $this->tallerB->id)->value('id');

        $this->telefonoDe($this->adminA);
        request()->attributes->remove('sucursal_id');
        $this->withHeader('X-Sucursal', (string) $otra)->getJson('/api/telefonos')->assertJsonPath('total', 0);
        request()->attributes->remove('sucursal_id');
        $this->withHeader('X-Sucursal', (string) $matriz->id)->getJson('/api/telefonos')->assertJsonPath('total', 1);
        // una sucursal de otro taller se ignora: se queda en la primera propia
        request()->attributes->remove('sucursal_id');
        $this->withHeader('X-Sucursal', (string) $ajena)->getJson('/api/telefonos')->assertJsonPath('total', 1);
    }

    public function test_la_suscripcion_vencida_bloquea_todo_menos_la_pantalla_de_suscripcion(): void
    {
        $this->tallerA->update(['estado' => Taller::PRUEBA, 'prueba_hasta' => today()->subDay()]);
        $this->comoTaller($this->adminA->fresh());
        $this->getJson('/api/telefonos')->assertStatus(402);
        $this->getJson('/api/suscripcion')->assertOk()->assertJsonPath('vigente', false);
        $this->getJson('/api/me')->assertOk();

        // el dueño del sistema no se bloquea
        $this->adminA->assignRole('Superadmin');
        $this->comoTaller($this->adminA->fresh());
        $this->getJson('/api/telefonos')->assertOk();
    }

    // ---------------------------------------------------------------- permisos

    public function test_permisos_por_rol(): void
    {
        $telefono = $this->telefonoDe($this->adminA);
        $tecnico = $this->usuario($this->tallerA, 'Tecnico');

        $this->comoTaller($tecnico);
        $this->getJson('/api/telefonos')->assertOk();
        $this->postJson("/api/telefonos/{$telefono->id}/accion", ['accion' => 'listo'])->assertOk();
        $this->postJson("/api/telefonos/{$telefono->id}/accion", ['accion' => 'abono', 'monto' => 10])->assertForbidden();
        $this->deleteJson("/api/telefonos/{$telefono->id}")->assertForbidden();
        $this->getJson('/api/cortes')->assertForbidden();
        $this->getJson('/api/usuarios')->assertForbidden();
        $this->getJson('/api/respaldo')->assertForbidden();
        $this->getJson('/api/admin/talleres')->assertForbidden();
    }

    public function test_solo_el_dueno_del_sistema_modifica_roles_y_otorga_superadmin(): void
    {
        $this->comoTaller($this->adminA);
        $this->getJson('/api/admin/talleres')->assertForbidden();
        $this->postJson('/api/roles', ['name' => 'Nuevo'])->assertForbidden();
        $this->postJson('/api/usuarios', [
            'name' => 'Escalado', 'email' => 'esc@test.mx', 'password' => 'password123', 'roles' => ['Superadmin'],
        ])->assertUnprocessable();
        $nombres = collect($this->getJson('/api/roles')->assertOk()->json())->pluck('name');
        $this->assertNotContains('Superadmin', $nombres);

        // un administrador tampoco puede cambiarle la contraseña al dueño del sistema
        $dueno = $this->usuario($this->tallerA, 'Superadmin');
        $this->putJson("/api/usuarios/{$dueno->id}", ['name' => 'X', 'email' => 'dueno@test.mx', 'password' => 'nuevaclave123'])->assertForbidden();

        $this->comoTaller($dueno);
        $this->getJson('/api/admin/talleres')->assertOk()->assertJsonPath('resumen.total', 2);
        $this->postJson('/api/roles', ['name' => 'Nuevo'])->assertCreated();
    }

    // ---------------------------------------------------------------- teléfonos y caja

    public function test_cobros_de_un_telefono_entran_a_la_caja(): void
    {
        $t = $this->telefonoDe($this->adminA);

        $this->assertSame(1, Pago::where('telefono_id', $t->id)->count());
        $this->assertSame('Anticipo', Pago::where('telefono_id', $t->id)->value('concepto'));
        $this->assertEquals(100.0, (float) Pago::where('telefono_id', $t->id)->sum('monto'));

        $this->postJson("/api/telefonos/{$t->id}/accion", ['accion' => 'abono', 'monto' => 150])->assertOk();
        $this->assertEquals(250.0, (float) $t->fresh()->pagado);

        $this->postJson("/api/telefonos/{$t->id}/accion", ['accion' => 'liquidar'])->assertOk();
        $this->assertEquals(500.0, (float) $t->fresh()->pagado);
        $this->assertEquals(0.0, $t->fresh()->saldo);
        $this->assertEquals(500.0, (float) Pago::where('telefono_id', $t->id)->sum('monto'));

        $this->postJson("/api/telefonos/{$t->id}/accion", ['accion' => 'liquidar'])->assertUnprocessable();
    }

    public function test_si_no_quedo_no_se_cobra_y_el_boton_regresa_a_en_taller(): void
    {
        $t = $this->telefonoDe($this->adminA);

        // "No quedó" pide el motivo y ofrece avisar por WhatsApp con él
        $this->postJson("/api/telefonos/{$t->id}/accion", ['accion' => 'noquedo'])->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $t->locatario->update(['whatsapp' => '5512345678']);
        $r = $this->postJson("/api/telefonos/{$t->id}/accion", ['accion' => 'noquedo', 'motivo' => 'Placa dañada'])->assertOk();
        $this->assertStringContainsString('no quedó (Placa dañada)', $r->json('aviso.texto'));
        $this->assertStringContainsString('Motivo: Placa dañada', rawurldecode($r->json('aviso.url')));
        $this->assertSame('Placa dañada', $t->fresh()->motivo_no_quedo);
        $this->assertEquals(0.0, $t->fresh()->saldo);
        $this->assertSame('NO SE COBRA', $t->fresh()->estado_pago);
        $this->postJson("/api/telefonos/{$t->id}/accion", ['accion' => 'liquidar'])->assertUnprocessable();

        // un texto personalizado sin {motivo} también lo lleva
        \App\Models\Ajuste::poner('mensaje_no_quedo', "Hola {locatario}, tu {modelo} no quedó.\n{taller}");
        $this->assertStringContainsString('Motivo: Placa dañada', rawurldecode(\App\Support\WhatsApp::aviso($t->fresh()->load('locatario'))));

        // otra vez el botón: regresa a "En taller" sin pedir motivo, y el motivo se borra
        $this->postJson("/api/telefonos/{$t->id}/accion", ['accion' => 'noquedo'])->assertOk();
        $this->assertSame(Telefono::EN_TALLER, $t->fresh()->resultado);
        $this->assertNull($t->fresh()->motivo_no_quedo);

        // desde el formulario también se pide al pasar a "No quedó"
        $base = ['locatario' => 'Don Pepe', 'prioridad' => 'MEDIA', 'fecha_recibido' => '2026-11-01', 'modelo' => 'MOTO G60',
            'total' => 500, 'pagado' => 100];
        $this->putJson("/api/telefonos/{$t->id}", $base + ['resultado' => 'NO QUEDÓ'])->assertUnprocessable()->assertJsonValidationErrors('motivo_no_quedo');
        $this->putJson("/api/telefonos/{$t->id}", $base + ['resultado' => 'NO QUEDÓ', 'motivo_no_quedo' => 'Sin refacción'])->assertOk();
        $this->assertSame('Sin refacción', $t->fresh()->motivo_no_quedo);
        // al volver a guardar sin escribirlo, se conserva
        $this->putJson("/api/telefonos/{$t->id}", $base + ['resultado' => 'NO QUEDÓ', 'notas' => 'x'])->assertOk();
        $this->assertSame('Sin refacción', $t->fresh()->motivo_no_quedo);
    }

    public function test_marcar_listo_ofrece_aviso_por_whatsapp_con_saldo(): void
    {
        $t = $this->telefonoDe($this->adminA, ['whatsapp' => '5512345678']);

        $r = $this->postJson("/api/telefonos/{$t->id}/accion", ['accion' => 'listo'])->assertOk();
        $url = $r->json('aviso.url');
        $this->assertStringStartsWith('https://wa.me/525512345678?text=', $url);
        $this->assertStringContainsString('Saldo pendiente: $400.00', rawurldecode($url));
        $this->assertNotNull($this->getJson("/api/telefonos/{$t->id}")->json('aviso_url'));
    }

    public function test_ya_entregado_no_se_avisa_que_pase_por_el(): void
    {
        $t = $this->telefonoDe($this->adminA, ['whatsapp' => '5512345678']);
        $this->postJson("/api/telefonos/{$t->id}/accion", ['accion' => 'entregado'])->assertOk();

        // entregado y debe: el WhatsApp solo le recuerda pasar a liquidar
        $texto = rawurldecode($this->getJson("/api/telefonos/{$t->id}")->json('aviso_url'));
        $this->assertStringContainsString('saldo pendiente de *$400.00*', $texto);
        $this->assertStringContainsString('pasa a liquidarlo', $texto);
        $this->assertStringNotContainsString('pasar por él', $texto);

        // entregado y luego marcado listo / no quedó: no ofrece el aviso de "pasa por él"
        $this->postJson("/api/telefonos/{$t->id}/accion", ['accion' => 'listo'])->assertOk()->assertJsonPath('aviso', null);
        $this->postJson("/api/telefonos/{$t->id}/accion", ['accion' => 'listo'])->assertOk();
        $this->postJson("/api/telefonos/{$t->id}/accion", ['accion' => 'noquedo', 'motivo' => 'Placa dañada'])
            ->assertOk()->assertJsonPath('aviso', null);
        // no quedó no cobra: ya no debe nada, no hay recordatorio
        $this->assertNull($this->getJson("/api/telefonos/{$t->id}")->json('aviso_url'));

        // ya pagado: sin aviso
        $this->postJson("/api/telefonos/{$t->id}/accion", ['accion' => 'listo'])->assertOk();
        $this->postJson("/api/telefonos/{$t->id}/accion", ['accion' => 'liquidar'])->assertOk();
        $this->assertNull($this->getJson("/api/telefonos/{$t->id}")->json('aviso_url'));
    }

    public function test_gasto_de_telefono_y_ganancia_solo_para_el_dueno(): void
    {
        $t = $this->telefonoDe($this->adminA, ['costo' => 180]);   // total 500
        $this->assertEquals(180.0, (float) $t->costo);
        $r = $this->getJson("/api/telefonos/{$t->id}")->assertOk();
        $this->assertEquals(320, $r->json('ganancia'));
        $resumen = $this->getJson('/api/telefonos')->json('resumen');
        $this->assertEquals(180, $resumen['gasto']);
        $this->assertEquals(320, $resumen['ganancia']);

        // al entregarlo, su ganancia entra al corte
        $this->postJson("/api/telefonos/{$t->id}/accion", ['accion' => 'entregado'])->assertOk();
        $g = $this->getJson('/api/cortes?fecha='.today()->toDateString())->json('ganancia.telefonos');
        $this->assertEquals(1, $g['cantidad']);
        $this->assertEquals(320, $g['ganancia']);

        // la recepcionista no ve el gasto ni puede cambiarlo
        $this->comoTaller($this->usuario($this->tallerA, 'Recepcionista'));
        $r = $this->getJson("/api/telefonos/{$t->id}")->assertOk()->json();
        $this->assertArrayNotHasKey('costo', $r);
        $this->assertArrayNotHasKey('ganancia', $r);
        $this->assertArrayNotHasKey('gasto', $this->getJson('/api/telefonos')->json('resumen'));
        $this->putJson("/api/telefonos/{$t->id}", [
            'locatario' => 'Don Pepe', 'prioridad' => 'MEDIA', 'fecha_recibido' => '2026-11-01', 'modelo' => 'MOTO G60',
            'total' => 500, 'pagado' => 100, 'resultado' => 'LISTO', 'costo' => 1,
        ])->assertOk();
        $this->assertEquals(180.0, (float) $t->fresh()->costo, 'Sin permiso no cambia el gasto');
    }

    public function test_al_eliminar_se_decide_que_pasa_con_los_cobros(): void
    {
        $conservar = $this->telefonoDe($this->adminA);
        $this->deleteJson("/api/telefonos/{$conservar->id}", ['cobros' => 'conservar'])->assertNoContent();
        $this->assertEquals(100.0, (float) Pago::sum('monto'));

        $quitar = $this->telefonoDe($this->adminA, ['modelo' => 'A15']);
        $this->deleteJson("/api/telefonos/{$quitar->id}", ['cobros' => 'quitar'])->assertNoContent();
        $this->assertEquals(100.0, (float) Pago::sum('monto'));
    }

    public function test_corte_de_caja_solo_cuenta_efectivo_y_toma_el_fondo_anterior(): void
    {
        $this->telefonoDe($this->adminA);   // 100 en efectivo
        $p = $this->productoDe($this->adminA);
        $this->comoTaller($this->adminA);
        $this->abrirCaja(200);
        $this->postJson('/api/ventas', [
            'lineas' => [['producto_id' => $p->id, 'cantidad' => 1, 'precio' => 100]], 'metodo' => 'TARJETA',
        ])->assertCreated();
        $this->postJson('/api/salidas', ['concepto' => 'Comida', 'monto' => 30, 'fecha' => now()->format('Y-m-d\TH:i')])->assertCreated();

        $hoy = today()->toDateString();
        $r = $this->getJson('/api/cortes?fecha='.$hoy)->assertOk();
        $r->assertJsonPath('entradas', 100);
        $r->assertJsonPath('total_salidas', 30);
        $this->assertEquals(100.0, $r->json('otros_metodos.TARJETA'));

        $this->postJson('/api/cortes', ['fecha' => $hoy, 'fondo' => 200, 'contado' => 265])->assertOk();
        $corte = Corte::first();
        $this->assertEquals(270.0, (float) $corte->esperado);   // 200 + 100 - 30
        $this->assertEquals(-5.0, (float) $corte->diferencia);

        // volver a guardar reemplaza, no duplica
        $this->postJson('/api/cortes', ['fecha' => $hoy, 'fondo' => 200, 'contado' => 270])->assertOk();
        $this->assertSame(1, Corte::count());

        $mañana = today()->addDay()->toDateString();
        $this->assertEquals(200.0, $this->getJson('/api/cortes?fecha='.$mañana)->json('fondo'));
    }

    public function test_abrir_y_cerrar_caja_con_el_fondo_contado(): void
    {
        $this->comoTaller($this->adminA);
        $hoy = today()->toDateString();

        // cerrada: no se puede cerrar; la vista dice que está cerrada
        $this->postJson('/api/cortes/cerrar', ['contado' => 100])->assertUnprocessable()->assertJsonPath('message', 'La caja está cerrada: ábrela primero.');
        $this->assertNull($this->getJson('/api/cortes?fecha='.$hoy)->json('apertura'));

        // abrir con 500 de fondo; no se puede abrir dos veces
        $this->postJson('/api/cortes/abrir', ['fondo' => 500, 'notas' => 'Turno mañana'])->assertOk()
            ->assertJsonPath('apertura.user.name', $this->adminA->name);
        $this->postJson('/api/cortes/abrir', ['fondo' => 100])->assertUnprocessable();
        $this->assertSame(1, \App\Models\AperturaCaja::count());

        // movimientos del turno: 100 de un teléfono y 30 de salida
        $this->telefonoDe($this->adminA);
        $this->comoTaller($this->adminA);
        $this->postJson('/api/salidas', ['concepto' => 'Comida', 'monto' => 30, 'fecha' => now()->format('Y-m-d\TH:i')])->assertCreated();

        // la pantalla de ver muestra la caja abierta y el fondo con que se abrió
        $v = $this->getJson('/api/cortes?fecha='.$hoy)->assertOk();
        $v->assertJsonPath('apertura.fondo', '500.00')->assertJsonPath('abierto', true);
        $this->assertEquals(500.0, $v->json('fondo'));

        // el técnico no puede abrir ni cerrar
        $tecnico = $this->usuario($this->tallerA, 'Tecnico');
        $this->comoTaller($tecnico);
        $this->postJson('/api/cortes/cerrar', ['contado' => 1])->assertForbidden();

        // cerrar: el corte usa el fondo de la apertura (500 + 100 - 30 = 570)
        $this->comoTaller($this->adminA);
        $this->postJson('/api/cortes/cerrar', ['contado' => 560, 'retiro' => 60])->assertOk()->assertJsonPath('corte.turno', 1);
        $corte = Corte::first();
        $this->assertEquals(500.0, (float) $corte->fondo);
        $this->assertEquals(570.0, (float) $corte->esperado);
        $this->assertEquals(-10.0, (float) $corte->diferencia);
        $this->assertEquals(500.0, (float) $corte->fondo_siguiente);
        $a = \App\Models\AperturaCaja::first();
        $this->assertNotNull($a->cerrada_at);
        $this->assertSame($corte->id, $a->corte_id);

        // ya cerrada: no se cierra otra vez y el fondo sugerido para abrir es lo que quedó
        $this->postJson('/api/cortes/cerrar', ['contado' => 1])->assertUnprocessable();
        $v = $this->getJson('/api/cortes?fecha='.$hoy)->json();
        $this->assertNull($v['apertura']);
        $this->assertEquals(500.0, $v['fondo_sugerido']);
    }

    public function test_corte_por_turnos_con_retiro_desglose_y_ganancia(): void
    {
        $this->travelTo(today()->setTime(10, 0));
        $this->telefonoDe($this->adminA);   // 100 en efectivo (teléfonos)
        $o = $this->ordenNueva(['costo_refaccion' => 300, 'costo_mano_obra' => 100]);
        $this->postJson("/api/ordenes/{$o['id']}/accion", ['accion' => 'abono', 'monto' => 300, 'metodo' => 'TARJETA'])->assertOk();   // 300 con tarjeta
        $hoy = today()->toDateString();

        $r = $this->getJson('/api/cortes?fecha='.$hoy)->assertOk();
        $r->assertJsonPath('turno', 1)->assertJsonPath('abierto', true);
        $desglose = collect($r->json('desglose'))->keyBy('area');
        $this->assertEquals(100, $desglose['telefonos']['EFECTIVO']);
        $this->assertEquals(300, $desglose['reparaciones']['TARJETA']);
        $this->assertCount(1, $r->json('por_empleado'));
        $this->assertEquals(400, $r->json('por_empleado.0.efectivo') + $r->json('por_empleado.0.otros'));

        // cierra el turno 1: contó 600 (fondo 500 + 100), retira 400 y deja 200 de fondo
        $this->travelTo(today()->setTime(15, 0));
        $this->postJson('/api/cortes', ['fecha' => $hoy, 'turno' => 1, 'fondo' => 500, 'contado' => 600, 'retiro' => 400])
            ->assertOk()->assertJsonPath('corte.fondo_siguiente', '200.00');
        $this->postJson('/api/cortes', ['fecha' => $hoy, 'turno' => 1, 'fondo' => 500, 'contado' => 600, 'retiro' => 700])
            ->assertUnprocessable()->assertJsonValidationErrors('retiro');

        // lo de la tarde entra al turno 2, que arranca con el fondo que dejó el 1
        $this->travelTo(today()->setTime(17, 0));
        $this->postJson("/api/ordenes/{$o['id']}/accion", ['accion' => 'estatus', 'estado' => 'reparado'])->assertOk();
        $this->postJson("/api/ordenes/{$o['id']}/accion", ['accion' => 'abono', 'monto' => 700])->assertOk();
        $t2 = $this->getJson('/api/cortes?fecha='.$hoy)->assertOk();
        $t2->assertJsonPath('turno', 2)->assertJsonPath('fondo', 200)->assertJsonPath('entradas', 700);
        $this->assertCount(1, $t2->json('turnos'));

        // la ganancia del turno 2 es la reparación que se terminó en él: 1000 - 300 - 100
        $t2->assertJsonPath('ganancia.reparaciones.cantidad', 1)->assertJsonPath('ganancia.reparaciones.ganancia', 600);

        // el turno 1 sigue con lo suyo
        $this->getJson("/api/cortes?fecha={$hoy}&turno=1")->assertJsonPath('entradas', 100)->assertJsonPath('abierto', false);

        // no se puede saltar un turno
        $this->postJson('/api/cortes', ['fecha' => $hoy, 'turno' => 5, 'fondo' => 200, 'contado' => 900])->assertUnprocessable();
        $this->postJson('/api/cortes', ['fecha' => $hoy, 'turno' => 2, 'fondo' => 200, 'contado' => 900])->assertOk();
        $this->assertSame(2, Corte::count());

        // la recepcionista (sin permiso de costos) no ve la ganancia
        $recepcion = $this->usuario($this->tallerA, 'Recepcionista');
        $this->comoTaller($recepcion);
        $this->assertArrayNotHasKey('ganancia', $this->getJson('/api/cortes?fecha='.$hoy)->json());

        // resumen por semana y exportar
        $this->comoTaller($this->adminA);
        $fila = $this->getJson('/api/cortes/resumen?agrupar=semana')->assertOk()->json('filas.0');
        $this->assertEquals(800, $fila['efectivo']);
        $this->assertEquals(300, $fila['tarjeta']);
        $this->assertEquals(2, $fila['cortes']);
        $this->assertEquals(1100, $fila['retiros']);   // 400 del turno 1 + 700 del 2 (sin retiro: deja el mismo fondo)
        $this->getJson('/api/cortes/resumen?agrupar=mes')->assertOk()->assertJsonCount(1, 'filas');
        $xlsx = $this->leerExcel($this->get('/api/cortes/exportar?agrupar=mes')->assertOk());
        $this->assertStringContainsString('Detalle de cortes', $xlsx);
        $this->assertStringContainsString('Resumen por mes', $xlsx);
    }

    public function test_exportar_telefonos_a_excel_sin_perder_digitos_del_imei(): void
    {
        $this->telefonoDe($this->adminA, ['imei' => '012345678901234']);
        $xlsx = $this->leerExcel($this->get('/api/telefonos/exportar')->assertOk());
        $this->assertStringContainsString('<t xml:space="preserve">012345678901234</t>', $xlsx);   // texto, no número
        $this->assertStringContainsString('<t xml:space="preserve">Don Pepe</t>', $xlsx);
        $this->assertStringContainsString('<v>500.00</v>', $xlsx);                                 // el total sí es número
    }

    public function test_whatsapp_api_se_configura_prueba_y_envia_con_plantilla(): void
    {
        $token = 'EAAG'.str_repeat('x', 40).'abcd';
        Http::fake([
            'graph.facebook.com/*/123456789/messages' => Http::response(['messages' => [['id' => 'wamid.prueba']]]),
            'graph.facebook.com/*/123456789*' => Http::response(['display_phone_number' => '+52 55 1111 2222', 'verified_name' => 'Taller A']),
        ]);
        $this->comoTaller($this->adminA);

        // sin activar: no envía
        $this->postJson('/api/whatsapp/enviar', ['numero' => '5512345678', 'texto' => 'Hola'])->assertUnprocessable();

        $this->putJson('/api/whatsapp-api', [
            'numero_id' => '123456789', 'token' => $token, 'plantilla' => 'aviso_taller', 'idioma' => 'es_MX',
            'dueno' => '55 9999 8888', 'encendida' => true,
        ])->assertOk()->assertJsonFragment(['message' => 'WhatsApp conectado: Taller A (+52 55 1111 2222). Los botones de WhatsApp ahora envían directo.']);

        // el token se guarda cifrado y nunca se regresa completo
        $this->assertNotSame($token, \App\Models\Ajuste::valor('wa_api_token'));
        $cfg = $this->getJson('/api/whatsapp-api')->assertOk()->json();
        $this->assertTrue($cfg['activa']);
        $this->assertSame('abcd', $cfg['token_final']);
        $this->assertStringNotContainsString($token, json_encode($cfg));
        $this->assertTrue($this->getJson('/api/me')->json('taller.whatsapp_api'));

        // con plantilla: el mensaje va en {{1}}, sin saltos de línea
        $this->postJson('/api/whatsapp/enviar', ['numero' => '5512345678', 'texto' => "Hola Juan\nTu equipo ya está listo"])->assertOk();
        Http::assertSent(fn (PeticionHttp $p) => str_ends_with($p->url(), '/messages')
            && $p['to'] === '525512345678'
            && $p['template']['name'] === 'aviso_taller'
            && $p['template']['components'][0]['parameters'][0]['text'] === 'Hola Juan | Tu equipo ya está listo'
            && $p->hasHeader('Authorization', 'Bearer '.$token));

        // sin número (el corte de caja) va al dueño
        $this->postJson('/api/whatsapp/enviar', ['texto' => 'Corte'])->assertOk();
        Http::assertSent(fn (PeticionHttp $p) => str_ends_with($p->url(), '/messages') && $p['to'] === '525599998888');
        $this->assertSame(2, WhatsappMensaje::where('estado', 'enviado')->count());

        // la recepcionista puede enviar pero no cambiar la configuración
        $this->comoTaller($this->usuario($this->tallerA, 'Recepcionista'));
        $this->putJson('/api/whatsapp-api', ['encendida' => false])->assertForbidden();
        $this->postJson('/api/whatsapp/enviar', ['numero' => '5512345678', 'texto' => 'Hola'])->assertOk();

        // el otro taller no tiene la API activa
        $this->comoTaller($this->adminB);
        $this->postJson('/api/whatsapp/enviar', ['numero' => '5512345678', 'texto' => 'Hola'])->assertUnprocessable();
    }

    public function test_whatsapp_api_explica_los_errores_de_meta(): void
    {
        $this->comoTaller($this->adminA);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 190, 'message' => 'Invalid OAuth access token']], 401)]);

        // no se activa si Meta no reconoce el token
        $r = $this->putJson('/api/whatsapp-api', ['numero_id' => '123456789', 'token' => 'EAAG'.str_repeat('y', 40), 'encendida' => true])
            ->assertUnprocessable();
        $this->assertStringContainsString('token no es válido', $r->json('message'));
        $this->assertFalse($this->getJson('/api/whatsapp-api')->json('activa'));
    }

    public function test_whatsapp_por_evolution_api_se_vincula_con_qr_y_envia(): void
    {
        config(['services.evolution.url' => 'http://evo.test', 'services.evolution.key' => 'clave-evo']);
        Http::fake([
            'evo.test/instance/connectionState/*' => Http::sequence()
                ->push(['message' => 'not found'], 404)             // la primera vez no existe
                ->push(['instance' => ['state' => 'open']])         // ya escanearon el QR
                ->whenEmpty(Http::response(['instance' => ['state' => 'open']])),
            'evo.test/instance/create' => Http::response(['instance' => ['instanceName' => 'x']], 201),
            'evo.test/instance/connect/*' => Http::response(['base64' => 'data:image/png;base64,QRQR']),
            'evo.test/message/sendText/*' => Http::response(['key' => ['id' => 'BAE5']], 201),
            'evo.test/instance/logout/*' => Http::response(['status' => 'SUCCESS']),
        ]);
        $this->comoTaller($this->adminA);
        $instancia = 'repapos-taller-'.$this->adminA->taller_id;

        // sin QR escaneado no se puede activar
        $this->getJson('/api/whatsapp-api')->assertJsonPath('evolution.disponible', true)->assertJsonPath('evolution.instancia', $instancia);
        $this->postJson('/api/whatsapp-api/evolution/conectar')->assertOk()->assertJsonPath('qr', 'data:image/png;base64,QRQR');
        Http::assertSent(fn (PeticionHttp $p) => str_ends_with($p->url(), '/instance/create') && $p['instanceName'] === $instancia);

        $this->putJson('/api/whatsapp-api', ['proveedor' => 'evolution', 'dueno' => '5599998888', 'encendida' => true])->assertOk();
        $this->assertTrue($this->getJson('/api/me')->json('taller.whatsapp_api'));

        $this->postJson('/api/whatsapp/enviar', ['numero' => '5512345678', 'texto' => "Hola\nya está listo"])->assertOk();
        Http::assertSent(fn (PeticionHttp $p) => str_contains($p->url(), "/message/sendText/{$instancia}")
            && $p['number'] === '525512345678' && $p['text'] === "Hola\nya está listo"
            && $p->hasHeader('apikey', 'clave-evo'));
        $this->assertSame('BAE5', WhatsappMensaje::latest('id')->value('meta_id'));

        // historial de mensajes: filtros y reenviar
        $h = $this->getJson('/api/whatsapp/mensajes')->assertOk();
        $h->assertJsonPath('conteo.total', 1)->assertJsonPath('conteo.enviados', 1)->assertJsonPath('data.0.telefono', '525512345678');
        $this->assertCount(0, $this->getJson('/api/whatsapp/mensajes?estado=fallido')->json('data'));
        $this->assertCount(1, $this->getJson('/api/whatsapp/mensajes?q=listo')->json('data'));
        $id = $h->json('data.0.id');
        $this->postJson("/api/whatsapp/mensajes/{$id}/reenviar")->assertOk();
        $this->getJson('/api/whatsapp/mensajes')->assertJsonPath('conteo.total', 2);

        // otro taller no ve ni reenvía los mensajes de este
        $this->comoTaller($this->adminB);
        $this->getJson('/api/whatsapp/mensajes')->assertJsonPath('conteo.total', 0);
        $this->postJson("/api/whatsapp/mensajes/{$id}/reenviar")->assertNotFound();
        $this->comoTaller($this->adminA);

        // desvincular apaga el envío directo
        $this->postJson('/api/whatsapp-api/evolution/desconectar')->assertOk();
        $this->assertFalse($this->getJson('/api/whatsapp-api')->json('activa'));
    }

    public function test_whatsapp_por_evolution_sin_servidor_configurado_avisa(): void
    {
        config(['services.evolution.url' => null, 'services.evolution.key' => null]);
        $this->comoTaller($this->adminA);
        $this->postJson('/api/whatsapp-api/evolution/conectar')->assertUnprocessable();
        $r = $this->putJson('/api/whatsapp-api', ['proveedor' => 'evolution', 'encendida' => true])->assertUnprocessable();
        $this->assertStringContainsString('EVOLUTION_URL', $r->json('message'));
    }

    public function test_whatsapp_api_avisa_si_pegaron_el_id_de_la_cuenta_y_sugiere_el_del_numero(): void
    {
        $this->comoTaller($this->adminA);
        Http::fake([
            'graph.facebook.com/*/999888777/phone_numbers*' => Http::response(['data' => [
                ['id' => '555444333', 'display_phone_number' => '+52 55 1111 2222', 'verified_name' => 'Mi Taller'],
            ]]),
            'graph.facebook.com/*/999888777*' => Http::response(['error' => [
                'code' => 100, 'message' => '(#100) Tried accessing nonexisting field (display_phone_number)',
            ]], 400),
        ]);

        $r = $this->putJson('/api/whatsapp-api', ['numero_id' => '999888777', 'token' => 'EAAG'.str_repeat('z', 40), 'encendida' => true])
            ->assertUnprocessable();
        $this->assertStringContainsString('no es el de un número de teléfono', $r->json('message'));
        $this->assertStringContainsString('ID 555444333', $r->json('message'));
    }

    public function test_saldo_a_favor_deposito_aplicar_devolver_y_eliminar(): void
    {
        $t = $this->telefonoDe($this->adminA, ['pagado' => 0]);   // debe 500
        $loc = Locatario::first();

        $this->postJson('/api/saldos/deposito', ['locatario' => 'don pepe', 'monto' => 300])->assertCreated();
        $this->assertSame(1, Locatario::count(), 'Busca sin importar mayúsculas: no duplica al locatario');
        $this->assertEquals(300.0, (float) Pago::sum('monto'), 'El depósito entra a la caja');
        $this->assertEquals(300.0, $loc->saldoAFavor());

        $this->postJson("/api/saldos/{$loc->id}/aplicar")->assertOk();
        $this->assertEquals(300.0, (float) $t->fresh()->pagado);
        $this->assertEquals(0.0, $loc->saldoAFavor());
        $this->assertEquals(300.0, (float) Pago::sum('monto'), 'Aplicar no es dinero nuevo en caja');

        // no se puede borrar un depósito que ya se usó
        $deposito = Credito::where('tipo', Credito::DEPOSITO)->first();
        $this->deleteJson("/api/saldos/movimiento/{$deposito->id}")->assertUnprocessable();

        $aplicado = Credito::where('tipo', Credito::APLICADO)->first();
        $this->deleteJson("/api/saldos/movimiento/{$aplicado->id}")->assertOk();
        $this->assertEquals(0.0, (float) $t->fresh()->pagado);
        $this->assertEquals(300.0, $loc->saldoAFavor());

        $this->postJson("/api/saldos/{$loc->id}/devolver", ['monto' => 400])->assertUnprocessable();
        $this->postJson("/api/saldos/{$loc->id}/devolver", ['monto' => 100])->assertOk();
        $this->assertEquals(200.0, $loc->saldoAFavor());
        $this->assertEquals(100.0, (float) Salida::sum('monto'));
    }

    public function test_saldo_a_favor_paga_primero_lo_entregado_y_luego_del_mas_antiguo_al_mas_nuevo(): void
    {
        // el más antiguo, pero sigue en el taller: debe 400
        $enTaller = $this->telefonoDe($this->adminA, ['fecha_recibido' => '2026-11-01', 'pagado' => 100]);
        // una venta a crédito de hoy por 160: el saldo a favor NO la paga (solo teléfonos)
        $p = $this->productoDe($this->adminA);
        $this->abrirCaja();
        $venta = Venta::findOrFail($this->postJson('/api/ventas', [
            'lineas' => [['producto_id' => $p->id, 'cantidad' => 2, 'precio' => 80]], 'metodo' => 'CRÉDITO', 'tipo' => 'LOCATARIO', 'locatario' => 'Don Pepe',
        ])->assertCreated()->json('venta.id'));
        // el más nuevo, ya entregado: debe 300
        $entregado = $this->telefonoDe($this->adminA, [
            'modelo' => 'A15', 'fecha_recibido' => today()->addDay()->toDateString(), 'total' => 300, 'pagado' => 0, 'entregado' => true,
        ]);
        $loc = Locatario::first();

        // 500 a favor: primero el teléfono entregado (300) y lo que sobra (200) al que sigue en taller; la venta no
        $this->postJson('/api/saldos/deposito', ['locatario' => 'Don Pepe', 'monto' => 500])->assertCreated();
        $plan = $this->getJson("/api/saldos?locatario={$loc->id}")->assertOk()->json('elegido.plan');
        $this->assertSame(['telefono', 'telefono'], array_column($plan, 'tipo'));
        $this->assertSame([$entregado->id, $enTaller->id], array_column($plan, 'id'));
        $this->assertSame([false, true], array_column($plan, 'parcial'));
        $this->assertEquals([300, 200], array_column($plan, 'monto'));

        $this->postJson("/api/saldos/{$loc->id}/aplicar")->assertOk();
        $this->assertEquals(0.0, $entregado->fresh()->saldo);
        $this->assertEquals(200.0, $enTaller->fresh()->saldo);
        $this->assertSame(Venta::PENDIENTE, $venta->fresh()->estatus, 'La venta a crédito sigue debiendo');
        $this->assertSame(0, Credito::whereNotNull('venta_id')->count());
        $this->assertEquals(0.0, $loc->saldoAFavor());
        $this->assertEquals(360.0, $loc->deuda());   // 200 del teléfono + 160 de la venta
    }

    public function test_al_filtrar_un_locatario_que_debe_se_puede_enviar_su_saldo_por_whatsapp(): void
    {
        // en taller con saldo: todavía no se cobra, no cuenta
        $this->telefonoDe($this->adminA, ['whatsapp' => '5512345678']);
        $loc = Locatario::first();
        $this->assertNull($this->getJson("/api/telefonos?locatario={$loc->id}")->json('cuenta'));

        // entregado y debe: aparece la cuenta, con su saldo a favor restado
        $this->telefonoDe($this->adminA, ['modelo' => 'A15', 'total' => 300, 'pagado' => 0, 'entregado' => true, 'whatsapp' => '5512345678']);
        $this->postJson('/api/saldos/deposito', ['locatario' => 'Don Pepe', 'monto' => 50])->assertCreated();
        $c = $this->getJson("/api/telefonos?locatario={$loc->id}")->assertOk()->json('cuenta');
        $this->assertSame(1, $c['telefonos']);
        $this->assertEquals(300, $c['debe']);
        $this->assertEquals(250, $c['a_pagar']);
        $this->assertStringStartsWith('https://wa.me/525512345678?text=', $c['url']);
        $texto = rawurldecode($c['url']);
        $this->assertStringContainsString('A15', $texto);
        $this->assertStringContainsString('Total a pagar: $250.00', $texto);

        // sin filtro de locatario no se manda
        $this->assertNull($this->getJson('/api/telefonos')->json('cuenta'));
    }

    public function test_liquidar_varios_telefonos_de_una_vez_con_forma_de_pago(): void
    {
        $a = $this->telefonoDe($this->adminA, ['modelo' => 'A15', 'total' => 300, 'pagado' => 100]);
        $b = $this->telefonoDe($this->adminA, ['modelo' => 'A25', 'total' => 500, 'pagado' => 0, 'entregado' => true]);
        $pagado = $this->telefonoDe($this->adminA, ['modelo' => 'A35', 'total' => 200, 'pagado' => 200]);
        $noQuedo = $this->telefonoDe($this->adminA, ['modelo' => 'A45', 'resultado' => 'NO QUEDÓ', 'motivo_no_quedo' => 'Placa']);
        $ajeno = $this->telefonoDe($this->adminB, ['modelo' => 'AJENO', 'total' => 900, 'pagado' => 0, 'locatario' => 'De otro taller']);

        $this->comoTaller($this->adminA);
        $this->postJson('/api/telefonos/liquidar', ['ids' => [$a->id], 'metodo' => 'CHEQUE', 'motivo' => 'x'])->assertStatus(422);
        // sin motivo no se puede
        $this->postJson('/api/telefonos/liquidar', ['ids' => [$a->id], 'metodo' => 'EFECTIVO'])->assertStatus(422)->assertJsonValidationErrors('motivo');

        $r = $this->postJson('/api/telefonos/liquidar', [
            'ids' => [$a->id, $b->id, $pagado->id, $noQuedo->id, $ajeno->id], 'metodo' => 'TRANSFERENCIA', 'motivo' => 'Pago semanal BBVA 123',
        ])->assertOk();
        $this->assertEquals([$a->id, $b->id], $r->json('liquidados'));
        $this->assertEquals(700, $r->json('total'));
        $this->assertCount(2, $r->json('saltados'));

        $this->assertEquals(300, $a->fresh()->pagado);
        $this->assertStringEndsWith('Pagado '.now()->format('d/m/Y').': Pago semanal BBVA 123', $a->fresh()->notas);
        $this->assertNull(Telefono::withoutGlobalScopes()->find($pagado->id)->notas ?: null);
        $this->assertEquals(500, $b->fresh()->pagado);
        $this->assertEquals(0, Telefono::withoutGlobalScopes()->find($ajeno->id)->pagado);
        $pagos = Pago::withoutGlobalScopes()->whereIn('telefono_id', [$a->id, $b->id])->where('concepto', 'like', 'Pago masivo%')->get();
        $this->assertCount(2, $pagos);
        $this->assertEquals(700, $pagos->sum('monto'));
        $this->assertSame(['TRANSFERENCIA'], $pagos->pluck('metodo')->unique()->values()->all());
        $this->assertSame('Pago masivo (2 teléfonos): Pago semanal BBVA 123', $pagos->first()->concepto);

        // nada que liquidar: avisa
        $this->postJson('/api/telefonos/liquidar', ['ids' => [$a->id], 'metodo' => 'EFECTIVO', 'motivo' => 'x'])->assertStatus(422);

        // sin permiso de cobrar
        $tecnico = $this->usuario($this->tallerA, 'Tecnico');
        $this->comoTaller($tecnico);
        $this->postJson('/api/telefonos/liquidar', ['ids' => [$b->id], 'metodo' => 'EFECTIVO', 'motivo' => 'x'])->assertForbidden();
    }

    public function test_al_filtrar_un_locatario_se_le_manda_la_lista_de_lo_que_puede_recoger_y_cuanto_es(): void
    {
        // en taller y entregados: no van en la lista
        $this->telefonoDe($this->adminA, ['whatsapp' => '5512345678']);
        $this->telefonoDe($this->adminA, ['modelo' => 'A05', 'resultado' => 'LISTO', 'entregado' => true, 'whatsapp' => '5512345678']);
        $loc = Locatario::first();
        $this->assertNull($this->getJson("/api/telefonos?locatario={$loc->id}")->json('por_entregar'));

        $this->telefonoDe($this->adminA, ['modelo' => 'A15', 'trabajo' => 'FRP', 'total' => 300, 'pagado' => 100, 'resultado' => 'LISTO', 'whatsapp' => '5512345678']);
        $this->telefonoDe($this->adminA, ['modelo' => 'REDMI 9', 'total' => 0, 'pagado' => 0, 'resultado' => 'NO QUEDÓ', 'motivo_no_quedo' => 'Placa dañada', 'whatsapp' => '5512345678']);

        $p = $this->getJson("/api/telefonos?locatario={$loc->id}")->assertOk()->json('por_entregar');
        $this->assertSame(1, $p['listos']);
        $this->assertSame(1, $p['no_quedaron']);
        $this->assertEquals(200, $p['total']);
        $this->assertStringStartsWith('https://wa.me/525512345678?text=', $p['url']);
        $texto = rawurldecode($p['url']);
        $this->assertStringContainsString('A15 (FRP): $200.00', $texto);
        $this->assertStringContainsString('REDMI 9', $texto);
        $this->assertStringNotContainsString('A05', $texto);
        $this->assertStringContainsString('Total a pagar al recoger: $200.00', $texto);

        $this->assertNull($this->getJson('/api/telefonos')->json('por_entregar'));
    }

    public function test_telefono_con_serie_imei_y_pin_y_busqueda_por_usb(): void
    {
        $t = $this->telefonoDe($this->adminA, ['serie' => ' rzcy3221lgt ', 'imei' => '35660 5223232618', 'pin' => '1234']);
        $this->assertSame('RZCY3221LGT', $t->serie);
        $this->assertSame('356605223232618', $t->imei);

        // el PIN va cifrado; se ve al abrir el teléfono, no en la lista
        $crudo = DB::table('telefonos')->where('id', $t->id)->value('pin');
        $this->assertStringNotContainsString('1234', $crudo);
        $this->assertSame('1234', $this->getJson("/api/telefonos/{$t->id}")->json('pin'));
        $this->assertArrayNotHasKey('pin', $this->getJson('/api/telefonos')->json('data.0'));

        // uno viejo con el IMEI en las notas
        $viejo = $this->telefonoDe($this->adminA, ['modelo' => 'IPHONE 11', 'notas' => 'IMEI 353912110000001']);
        $this->telefonoDe($this->adminA, ['modelo' => 'OTRO']);

        // el teléfono conectado por USB: por serie, por IMEI o por lo que haya en las notas
        $ids = fn (string $ident) => collect($this->getJson('/api/telefonos?ident='.$ident)->json('data'))->pluck('id')->all();
        $this->assertSame([$t->id], $ids('RZCY3221LGT'));
        $this->assertSame([$t->id], $ids('000,356605223232618'));
        $this->assertSame([$viejo->id], $ids('353912110000001'));
        $this->assertSame([], $ids('NOEXISTE123'));
        // y la búsqueda escrita también encuentra por serie
        $this->assertSame([$t->id], collect($this->getJson('/api/telefonos?q=3221LG')->json('data'))->pluck('id')->all());

        // otro taller no lo encuentra
        $this->comoTaller($this->adminB);
        $this->assertSame([], $this->getJson('/api/telefonos?ident=RZCY3221LGT')->json('data'));
    }

    public function test_whatsapp_de_locatarios_en_su_propia_pestana(): void
    {
        $t = $this->telefonoDe($this->adminA);
        $id = $t->locatario_id;

        $this->getJson('/api/whatsapp/locatarios')->assertOk()->assertJsonPath('0.nombre', 'Don Pepe');
        $this->putJson('/api/whatsapp/locatarios', ['whatsapp' => [$id => '55 1234-5678']])->assertOk();
        $this->assertSame('5512345678', Locatario::withoutGlobalScopes()->find($id)->whatsapp);
        $this->putJson('/api/whatsapp/locatarios', ['whatsapp' => [$id => '123']])->assertUnprocessable()->assertJsonValidationErrors("whatsapp.{$id}");
        $this->assertArrayNotHasKey('locatarios', $this->getJson('/api/configuracion')->json(), 'Ya no van en Configuración');

        // otro taller no puede cambiar el número de un locatario ajeno
        $this->comoTaller($this->adminB);
        $this->assertSame([], $this->getJson('/api/whatsapp/locatarios')->json());
        $this->putJson('/api/whatsapp/locatarios', ['whatsapp' => [$id => '5599999999']])->assertOk();
        $this->assertSame('5512345678', Locatario::withoutGlobalScopes()->find($id)->whatsapp);
    }

    public function test_resumen_por_locatario_y_estado_de_cuenta(): void
    {
        $t = $this->telefonoDe($this->adminA);
        $this->postJson("/api/telefonos/{$t->id}/accion", ['accion' => 'entregado'])->assertOk();

        $fila = $this->getJson('/api/resumen')->assertOk()->json('0');
        $this->assertEquals(400.0, $fila['debe']);
        $this->assertSame(1, $fila['entregados_deben']);
        $this->assertStringContainsString('Total a pagar: $400.00', rawurldecode($fila['cuenta_url']));
    }

    // ---------------------------------------------------------------- inventario y ventas

    public function test_solo_se_vende_con_la_caja_abierta_y_de_hoy(): void
    {
        $p = $this->productoDe($this->adminA);
        $venta = ['lineas' => [['producto_id' => $p->id, 'cantidad' => 1, 'precio' => 100]], 'metodo' => 'EFECTIVO'];

        // caja cerrada: ni en el punto de venta ni en la venta rápida del inventario
        $this->getJson('/api/ventas/catalogo')->assertJsonPath('sin_caja', 'La caja está cerrada: ábrela con su fondo para poder vender.');
        $this->postJson('/api/ventas', $venta)->assertUnprocessable()->assertJsonPath('message', 'La caja está cerrada: ábrela con su fondo para poder vender.');
        $this->postJson("/api/inventario/{$p->id}/movimiento", ['tipo' => 'venta', 'piezas' => 1])->assertUnprocessable();

        // abierta desde ayer: primero su corte
        $this->abrirCaja(100);
        \App\Models\AperturaCaja::query()->update(['fecha' => today()->subDay()]);
        $this->getJson('/api/ventas/catalogo')->assertJsonPath('sin_caja', fn ($m) => str_contains($m, 'abre la de hoy'));
        $this->postJson('/api/ventas', $venta)->assertUnprocessable();
        $this->postJson('/api/cortes/cerrar', ['contado' => 100])->assertOk();

        $this->abrirCaja(100);
        $this->getJson('/api/ventas/catalogo')->assertJsonPath('sin_caja', null);
        $this->postJson('/api/ventas', $venta)->assertCreated();
        $this->assertSame(9, DB::table('existencias')->where('producto_id', $p->id)->value('cantidad'));
    }

    public function test_venta_descuenta_existencia_y_cobra_en_caja(): void
    {
        $p = $this->productoDe($this->adminA);
        $this->abrirCaja();

        $r = $this->postJson('/api/ventas', [
            'lineas' => [['producto_id' => $p->id, 'cantidad' => 3, 'precio' => 100]], 'metodo' => 'EFECTIVO', 'descuento' => 50, 'recibido' => 300,
        ])->assertCreated();
        $venta = Venta::findOrFail($r->json('venta.id'));

        $this->assertEquals(250.0, (float) $venta->total);
        $this->assertEquals(50.0, $venta->cambio);
        $this->assertEquals(7, $p->existencia()->first()->cantidad);
        $this->assertEquals(250.0, (float) Pago::where('venta_id', $venta->id)->sum('monto'));
        $this->assertEquals(70.0, $venta->ganancia);   // 250 - 3 x 60

        $this->postJson('/api/ventas', [
            'lineas' => [['producto_id' => $p->id, 'cantidad' => 99, 'precio' => 100]], 'metodo' => 'EFECTIVO',
        ])->assertUnprocessable();
        $this->assertEquals(7, $p->existencia()->first()->cantidad);

        $this->postJson('/api/ventas', [
            'lineas' => [['producto_id' => $p->id, 'cantidad' => 1, 'precio' => 100]], 'metodo' => 'EFECTIVO', 'recibido' => 50,
        ])->assertUnprocessable();
    }

    public function test_solo_se_vende_a_credito_a_locatarios_y_los_abonos_la_liquidan(): void
    {
        $p = $this->productoDe($this->adminA);
        $this->abrirCaja();
        $linea = [['producto_id' => $p->id, 'cantidad' => 2, 'precio' => 80]];

        $this->postJson('/api/ventas', ['lineas' => $linea, 'metodo' => 'CRÉDITO'])->assertUnprocessable();

        Locatario::create(['nombre' => 'Don Pepe']);
        $r = $this->postJson('/api/ventas', ['lineas' => $linea, 'metodo' => 'CRÉDITO', 'tipo' => 'LOCATARIO', 'locatario' => 'Don Pepe'])->assertCreated();
        $venta = Venta::findOrFail($r->json('venta.id'));

        $this->assertSame(Venta::PENDIENTE, $venta->estatus);
        $this->assertEquals(0.0, (float) Pago::where('venta_id', $venta->id)->sum('monto'), 'A crédito no entra dinero');
        $this->assertEquals(160.0, Locatario::first()->deuda());

        $this->postJson("/api/ventas/{$venta->id}/abonar", ['monto' => 200, 'metodo' => 'EFECTIVO'])->assertUnprocessable();
        $this->postJson("/api/ventas/{$venta->id}/abonar", ['monto' => 160, 'metodo' => 'EFECTIVO'])->assertOk();
        $this->assertSame(Venta::PAGADA, $venta->fresh()->estatus);
    }

    public function test_devolucion_reparte_descuento_regresa_piezas_y_dinero(): void
    {
        $p = $this->productoDe($this->adminA);
        $this->abrirCaja();
        $r = $this->postJson('/api/ventas', [
            'lineas' => [['producto_id' => $p->id, 'cantidad' => 2, 'precio' => 100]], 'metodo' => 'EFECTIVO', 'descuento' => 20,
        ])->assertCreated();
        $venta = Venta::findOrFail($r->json('venta.id'));
        $detalle = $venta->detalles()->first();

        $this->postJson("/api/ventas/{$venta->id}/devolver", ['piezas' => [$detalle->id => 1]])->assertOk();
        $venta->refresh();
        $this->assertEquals(90.0, (float) $venta->devuelto);    // 100 x (180/200)
        $this->assertEquals(90.0, $venta->neto);
        $this->assertEquals(9, $p->existencia()->first()->cantidad);
        $this->assertEquals(90.0, (float) Pago::where('venta_id', $venta->id)->sum('monto'));

        $this->postJson("/api/ventas/{$venta->id}/devolver", ['piezas' => [$detalle->id => 5]])->assertUnprocessable();
    }

    public function test_cancelar_venta_regresa_piezas_y_solo_lo_hace_el_administrador(): void
    {
        $p = $this->productoDe($this->adminA);
        $this->abrirCaja();
        $r = $this->postJson('/api/ventas', ['lineas' => [['producto_id' => $p->id, 'cantidad' => 2, 'precio' => 100]], 'metodo' => 'EFECTIVO'])->assertCreated();
        $venta = Venta::findOrFail($r->json('venta.id'));

        $this->comoTaller($this->usuario($this->tallerA, 'Empleado'));
        $this->postJson("/api/ventas/{$venta->id}/cancelar")->assertForbidden();

        $this->comoTaller($this->adminA);
        $this->postJson("/api/ventas/{$venta->id}/cancelar")->assertOk();
        $this->assertSame(Venta::CANCELADA, $venta->fresh()->estatus);
        $this->assertEquals(10, $p->existencia()->first()->cantidad);
        $this->assertEquals(0.0, (float) Pago::where('venta_id', $venta->id)->sum('monto'));
        $this->postJson("/api/ventas/{$venta->id}/cancelar")->assertUnprocessable();
    }

    public function test_precio_de_locatario_y_traspaso_entre_sucursales(): void
    {
        $p = $this->productoDe($this->adminA);
        $this->assertEquals(80.0, $p->precioPara(Venta::LOCATARIO));
        $this->assertEquals(100.0, $p->precioPara(Venta::CLIENTE));

        $otra = $this->postJson('/api/sucursales', ['nombre' => 'Plaza'])->assertCreated()->json('sucursal.id');
        $this->postJson("/api/inventario/{$p->id}/movimiento", ['tipo' => 'traspaso', 'piezas' => 4, 'destino' => $otra])->assertOk();
        $this->assertEquals(6, DB::table('existencias')->where('producto_id', $p->id)->where('sucursal_id', '!=', $otra)->value('cantidad'));
        $this->assertEquals(4, DB::table('existencias')->where('producto_id', $p->id)->where('sucursal_id', $otra)->value('cantidad'));

        $this->postJson("/api/inventario/{$p->id}/movimiento", ['tipo' => 'traspaso', 'piezas' => 99, 'destino' => $otra])->assertUnprocessable();
    }

    public function test_entrada_pagada_de_caja_registra_la_salida(): void
    {
        $p = $this->productoDe($this->adminA);
        $this->postJson("/api/inventario/{$p->id}/movimiento", ['tipo' => 'entrada', 'piezas' => 5, 'importe' => 300, 'de_caja' => true])->assertOk();
        $this->assertEquals(15, $p->existencia()->first()->cantidad);
        $this->assertEquals(300.0, (float) Salida::sum('monto'));
    }

    // ---------------------------------------------------------------- órdenes de clientes finales

    private function ordenNueva(array $extra = []): array
    {
        $this->comoTaller($this->adminA);

        return $this->postJson('/api/ordenes', $extra + [
            'cliente_nuevo' => ['nombre' => 'Carlos', 'apellido' => 'Ramírez', 'telefono' => '55 1234-5678'],
            'equipo_nuevo' => ['tipo' => 'celular', 'marca' => 'Apple', 'modelo' => 'iPhone 13', 'imei' => '353912110000001'],
            'falla_reportada' => 'Pantalla rota',
            'costo_estimado' => 1000,
            'bloqueo_tipo' => 'pin',
            'bloqueo_valor' => '1234',
            'revision' => ['bateria' => 'si', 'golpes' => 'no', 'inventado' => 'si'],
        ])->assertCreated()->json();
    }

    public function test_orden_nueva_asigna_folio_sin_anticipo_y_cifra_el_pin(): void
    {
        $o = $this->ordenNueva();
        $this->assertSame(1, $o['folio']);
        $this->assertSame(32, strlen($o['token']));
        $this->assertEquals(1000.0, $o['saldo'], 'Ya no hay anticipo: se cobra con abonos desde la ficha');
        $this->assertSame(['bateria' => 'si', 'golpes' => 'no'], $o['revision'], 'Solo se guardan los puntos válidos');

        $this->assertSame(0, Pago::where('orden_id', $o['id'])->count());

        // en la base va cifrado; la ficha lo muestra y el listado no
        $crudo = DB::table('ordenes_reparacion')->where('id', $o['id'])->value('bloqueo_valor');
        $this->assertNotSame('1234', $crudo);
        $this->assertStringNotContainsString('1234', $crudo);
        $this->assertSame('1234', $o['bloqueo_valor']);
        $this->assertArrayNotHasKey('bloqueo_valor', $this->getJson('/api/ordenes')->json('data.0'));

        // el segundo folio es consecutivo y por taller
        $this->assertSame(2, $this->ordenNueva(['bloqueo_tipo' => 'ninguno', 'bloqueo_valor' => null])['folio']);
        $this->assertSame(1, Cliente::count(), 'Mismo teléfono: reutiliza al cliente');
        $this->assertSame('5512345678', Cliente::first()->telefono);
    }

    public function test_el_qr_del_ticket_encuentra_su_orden_sin_contar_como_visita(): void
    {
        $o = $this->ordenNueva();
        $this->ordenNueva();
        $this->getJson('/api/ordenes?q='.$o['token'])->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $o['id']);
        $this->getJson('/api/ordenes?q='.substr($o['token'], 0, 20))->assertJsonPath('total', 0);
        $this->assertSame(0, (int) OrdenReparacion::withoutGlobalScopes()->find($o['id'])->consultas_cliente);
        // el de otro taller no se abre
        $this->comoTaller($this->adminB);
        $this->getJson('/api/ordenes?q='.$o['token'])->assertJsonPath('total', 0);
    }

    public function test_cliente_firma_de_enterado_su_orden(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $o = $this->ordenNueva();
        $token = $o['token'];
        $this->assertStringEndsWith("/firmar/orden/{$token}", $o['enlaces']['firma']);
        $this->assertStringContainsString(rawurlencode('Firma de enterado aquí'), $o['enlaces']['whatsapp_ticket']);
        $this->assertStringStartsWith('https://wa.me/525512345678?text=', $o['enlaces']['whatsapp_firma']);

        // la página pública enseña la nota y los términos, sin firma todavía
        $p = $this->getJson("/api/publico/firma/orden/{$token}")->assertOk()
            ->assertJsonPath('folio', '1')->assertJsonPath('cliente', 'Carlos Ramírez')->assertJsonPath('firmado', null);
        $this->assertContains(['Falla', 'Pantalla rota'], $p->json('filas'));
        $this->getJson('/api/publico/firma/orden/no-existe-este-token-xx')->assertNotFound();
        $this->getJson("/api/publico/firma/otra-cosa/{$token}")->assertNotFound();

        $png = 'data:image/png;base64,'.base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $this->postJson("/api/publico/firma/orden/{$token}", ['firma' => $png, 'nombre' => 'Carlos'])->assertJsonValidationErrors('acepto');
        $this->postJson("/api/publico/firma/orden/{$token}", ['firma' => 'data:image/png;base64,AAAA', 'nombre' => 'Carlos', 'acepto' => true])->assertStatus(422);
        $this->postJson("/api/publico/firma/orden/{$token}", ['firma' => $png, 'nombre' => 'Carlos R.', 'acepto' => true])->assertOk()
            ->assertJsonPath('firmado.nombre', 'Carlos R.');
        // ya firmada: con el enlace no se puede volver a firmar
        $this->postJson("/api/publico/firma/orden/{$token}", ['firma' => $png, 'nombre' => 'Otro', 'acepto' => true])->assertStatus(422);

        $orden = \App\Models\OrdenReparacion::withoutGlobalScopes()->findOrFail($o['id']);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($orden->firma_ruta);
        $ficha = $this->getJson("/api/ordenes/{$o['id']}")->assertOk();
        $this->assertStringStartsWith('data:image/png;base64,', $ficha->json('firma_imagen'));
        $this->assertArrayNotHasKey('firma_ruta', $ficha->json());
        $this->assertStringNotContainsString(rawurlencode('Firma de enterado aquí'), $ficha->json('enlaces.whatsapp_ticket'));
        $this->get("/api/ordenes/{$o['id']}/pdf")->assertOk();

        // en el taller se quita para que vuelva a firmar
        $this->deleteJson("/api/ordenes/{$o['id']}/firma")->assertOk();
        $this->getJson("/api/publico/firma/orden/{$token}")->assertJsonPath('firmado', null);
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing($orden->firma_ruta);
    }

    public function test_cambio_de_estado_abono_y_no_quedo(): void
    {
        $o = $this->ordenNueva();
        $id = $o['id'];

        $r = $this->postJson("/api/ordenes/{$id}/accion", ['accion' => 'estatus', 'estado' => 'reparado'])->assertOk();
        $this->assertStringStartsWith('https://wa.me/525512345678', $r->json('aviso.url'));
        $this->assertStringContainsString('/orden/'.$o['token'], rawurldecode($r->json('aviso.url')));

        $this->postJson("/api/ordenes/{$id}/accion", ['accion' => 'abono', 'monto' => 200])->assertOk();
        $this->assertEquals(200.0, (float) OrdenReparacion::find($id)->pagado);
        $this->postJson("/api/ordenes/{$id}/accion", ['accion' => 'liquidar'])->assertOk();
        $this->assertEquals(1000.0, (float) OrdenReparacion::find($id)->pagado);
        $this->postJson("/api/ordenes/{$id}/accion", ['accion' => 'liquidar'])->assertUnprocessable();

        // entregado ya no es estatus: se marca aparte y el estatus (Listo) se queda
        $this->postJson("/api/ordenes/{$id}/accion", ['accion' => 'estatus', 'estado' => 'entregado'])->assertUnprocessable();
        $this->postJson("/api/ordenes/{$id}/accion", ['accion' => 'entregar'])->assertOk()
            ->assertJsonPath('orden.entregado', true)->assertJsonPath('orden.estado', 'reparado');
        $this->assertNotNull(OrdenReparacion::find($id)->fecha_entrega_real);
        $this->postJson("/api/ordenes/{$id}/accion", ['accion' => 'entregar'])->assertUnprocessable();
        $this->getJson('/api/ordenes?estado=abiertas')->assertJsonPath('total', 0);
        $this->getJson('/api/ordenes?estado=entregadas')->assertJsonPath('total', 1);
        $this->postJson("/api/ordenes/{$id}/accion", ['accion' => 'quitar_entrega'])->assertOk()->assertJsonPath('orden.entregado', false);

        $o2 = $this->ordenNueva(['bloqueo_tipo' => 'ninguno', 'bloqueo_valor' => null]);
        // "No quedó" pide el motivo; va en el aviso y en la página pública
        $this->postJson("/api/ordenes/{$o2['id']}/accion", ['accion' => 'estatus', 'estado' => 'no_quedo'])
            ->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $r = $this->postJson("/api/ordenes/{$o2['id']}/accion", ['accion' => 'estatus', 'estado' => 'no_quedo', 'motivo' => 'Placa en corto'])->assertOk();
        $this->assertStringContainsString('Motivo: Placa en corto', rawurldecode($r->json('aviso.url')));
        $this->assertEquals(0.0, OrdenReparacion::find($o2['id'])->saldo, 'Si no quedó, no se cobra');
        $this->getJson("/api/publico/orden/{$o2['token']}")->assertJsonPath('motivo_rechazo', 'Placa en corto');
    }

    public function test_liberacion_solo_tiene_4_estatus_y_el_rechazo_pide_motivo(): void
    {
        $o = $this->ordenNueva(['bloqueos' => ['frp', 'icloud']]);
        $id = $o['id'];
        $this->assertTrue($o['es_liberacion']);
        $this->assertSame('recibido', $o['estado']);

        // los estatus de reparación no se permiten en una liberación
        foreach (['diagnostico', 'en_reparacion', 'esperando_repuesto', 'no_quedo', 'entregado', 'cancelado'] as $estado) {
            $this->postJson("/api/ordenes/{$id}/accion", ['accion' => 'estatus', 'estado' => $estado])
                ->assertUnprocessable()->assertJsonValidationErrors('estado');
        }

        $this->postJson("/api/ordenes/{$id}/accion", ['accion' => 'estatus', 'estado' => 'en_proceso'])->assertOk()
            ->assertJsonPath('orden.estado_texto', 'EN PROCESO');

        // rechazar sin motivo no pasa; con motivo se guarda, no se cobra y el aviso lo lleva
        $this->postJson("/api/ordenes/{$id}/accion", ['accion' => 'estatus', 'estado' => 'rechazado'])
            ->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $r = $this->postJson("/api/ordenes/{$id}/accion", ['accion' => 'estatus', 'estado' => 'rechazado', 'motivo' => 'Reportado por robo'])
            ->assertOk()->assertJsonPath('orden.motivo_rechazo', 'Reportado por robo');
        $this->assertEquals(0.0, OrdenReparacion::find($id)->saldo, 'Si se rechazó, no se cobra');
        $this->assertStringContainsString('Motivo: Reportado por robo', rawurldecode($r->json('aviso.url')));

        // la página pública sabe que es liberación y le dice al cliente por qué se rechazó
        $this->getJson("/api/publico/orden/{$o['token']}")->assertOk()
            ->assertJsonPath('es_liberacion', true)
            ->assertJsonPath('estado_texto', 'RECHAZADO')
            ->assertJsonPath('motivo_rechazo', 'Reportado por robo');

        // al salir de rechazado el motivo se borra
        $this->postJson("/api/ordenes/{$id}/accion", ['accion' => 'estatus', 'estado' => 'reparado'])->assertOk();
        $this->assertNull(OrdenReparacion::find($id)->motivo_rechazo);

        // una reparación normal no acepta los estatus de liberación
        $normal = $this->ordenNueva();
        $this->postJson("/api/ordenes/{$normal['id']}/accion", ['accion' => 'estatus', 'estado' => 'en_proceso'])->assertUnprocessable();
        $this->postJson("/api/ordenes/{$normal['id']}/accion", ['accion' => 'estatus', 'estado' => 'rechazado', 'motivo' => 'x'])->assertUnprocessable();
    }

    public function test_abonar_a_locatario_reparte_en_trabajos_hechos_con_forma_de_pago_y_nota(): void
    {
        // entregado más nuevo, listo más viejo, en taller (no cuenta), no quedó (no cuenta)
        $entregado = $this->telefonoDe($this->adminA, ['fecha_recibido' => '2026-11-05', 'total' => 300, 'pagado' => 0]);
        $this->postJson("/api/telefonos/{$entregado->id}/accion", ['accion' => 'entregado'])->assertOk();
        $listo = $this->telefonoDe($this->adminA, ['fecha_recibido' => '2026-11-01', 'total' => 500, 'pagado' => 100, 'resultado' => 'LISTO']);
        $enTaller = $this->telefonoDe($this->adminA, ['fecha_recibido' => '2026-10-01', 'total' => 900, 'pagado' => 0]);
        $loc = $entregado->locatario_id;

        $this->getJson("/api/abono-locatario/{$loc}?monto=500")->assertOk()
            ->assertJsonPath('debe_hechos', 700)->assertJsonPath('trabajos', 2)
            ->assertJsonPath('plan.0.id', $entregado->id)->assertJsonPath('plan.0.monto', 300)
            ->assertJsonPath('plan.1.id', $listo->id)->assertJsonPath('plan.1.monto', 200)->assertJsonPath('plan.1.parcial', true);

        $r = $this->postJson("/api/abono-locatario/{$loc}", ['monto' => 800, 'metodo' => 'TRANSFERENCIA', 'nota' => 'BBVA folio 123'])
            ->assertCreated()
            ->assertJsonPath('nota_pago.sobrante', 100)
            ->assertJsonPath('nota_pago.plan.1.queda', 0);
        $this->assertStringContainsString('BBVA', $r->json('nota_pago.whatsapp'));

        $this->assertEquals(300.0, (float) $entregado->fresh()->pagado);
        $this->assertEquals(500.0, (float) $listo->fresh()->pagado);
        $this->assertEquals(0.0, (float) $enTaller->fresh()->pagado);
        // cada parte entró a la caja con la forma de pago y la nota; el sobrante, como saldo a favor
        $pagos = Pago::where('locatario_id', $loc)->where('concepto', 'like', '%BBVA folio 123%')->get();
        $this->assertCount(3, $pagos);
        $this->assertEquals(800.0, (float) $pagos->sum('monto'));
        $this->assertTrue($pagos->every(fn ($p) => $p->metodo === 'TRANSFERENCIA'));
        $this->assertEquals(100.0, Locatario::find($loc)->saldoAFavor());

        $this->postJson("/api/abono-locatario/{$loc}", ['monto' => 50])->assertUnprocessable();
    }

    public function test_plantillas_de_servicio_por_taller(): void
    {
        $this->comoTaller($this->adminA);
        $this->postJson('/api/plantillas-servicio', ['nombre' => ' FRP  por ISP ', 'precio' => 250])->assertCreated()
            ->assertJsonPath('plantilla.nombre', 'FRP por ISP');
        $this->postJson('/api/plantillas-servicio', ['nombre' => 'FRP normal', 'precio' => 100])->assertCreated();
        // mismo nombre: actualiza el precio en vez de duplicar
        $this->postJson('/api/plantillas-servicio', ['nombre' => 'FRP por ISP', 'precio' => 280])->assertOk();
        $this->getJson('/api/plantillas-servicio')->assertOk()->assertJsonCount(2)
            ->assertJsonPath('0.nombre', 'FRP normal')->assertJsonPath('1.precio', 280);
        $this->postJson('/api/plantillas-servicio', ['nombre' => '', 'precio' => 1])->assertUnprocessable();

        // otro taller no las ve ni las puede borrar
        $id = PlantillaServicio::withoutGlobalScopes()->where('nombre', 'FRP normal')->value('id');
        $this->comoTaller($this->adminB);
        $this->getJson('/api/plantillas-servicio')->assertOk()->assertJsonCount(0);
        $this->deleteJson("/api/plantillas-servicio/{$id}")->assertNotFound();

        $this->comoTaller($this->adminA);
        $this->deleteJson("/api/plantillas-servicio/{$id}")->assertOk();
        $this->getJson('/api/plantillas-servicio')->assertJsonCount(1);
    }

    public function test_quitar_un_abono_mal_capturado_mientras_su_turno_no_tenga_corte(): void
    {
        $this->travelTo(today()->setTime(10, 0));
        $o = $this->ordenNueva();
        $this->postJson("/api/ordenes/{$o['id']}/accion", ['accion' => 'abono', 'monto' => 500])->assertOk();
        $pago = Pago::where('orden_id', $o['id'])->firstOrFail();

        $this->postJson("/api/ordenes/{$o['id']}/accion", ['accion' => 'quitar_cobro', 'pago_id' => $pago->id])->assertOk()
            ->assertJsonPath('orden.saldo', 1000);
        $this->assertSame(0, Pago::where('orden_id', $o['id'])->count());
        $this->assertEquals(0.0, (float) OrdenReparacion::find($o['id'])->pagado);

        // un cobro que ya entró en un corte cerrado no se puede quitar
        $this->postJson("/api/ordenes/{$o['id']}/accion", ['accion' => 'abono', 'monto' => 200])->assertOk();
        $pago = Pago::where('orden_id', $o['id'])->firstOrFail();
        $this->travelTo(today()->setTime(15, 0));
        $this->postJson('/api/cortes', ['fecha' => today()->toDateString(), 'turno' => 1, 'fondo' => 0, 'contado' => 200])->assertOk();
        $this->postJson("/api/ordenes/{$o['id']}/accion", ['accion' => 'quitar_cobro', 'pago_id' => $pago->id])->assertUnprocessable();
        $this->assertEquals(200.0, (float) OrdenReparacion::find($o['id'])->pagado);

        // y no se puede quitar el cobro de otra orden
        $otra = $this->ordenNueva();
        $this->postJson("/api/ordenes/{$otra['id']}/accion", ['accion' => 'quitar_cobro', 'pago_id' => $pago->id])->assertNotFound();
    }

    public function test_varios_telefonos_en_una_orden_un_ticket_y_un_cobro(): void
    {
        $o = $this->ordenNueva(['otros' => [
            ['marca' => 'Samsung', 'modelo' => 'A15', 'falla_reportada' => 'No carga', 'costo_estimado' => 400],
            ['marca' => 'Motorola', 'modelo' => 'G24', 'falla_reportada' => 'Cuenta Google', 'costo_estimado' => 600,
                'bloqueos' => ['frp'], 'bloqueo_tipo' => 'pin', 'bloqueo_valor' => '0000'],
        ]]);

        // cada teléfono es su propia orden (folio, falla, precio, estatus), del mismo cliente y del mismo grupo
        $this->assertCount(3, $o['grupo_ordenes']);
        $this->assertSame([1, 2, 3], array_column($o['grupo_ordenes'], 'folio'));
        $this->assertSame([false, false, true], array_column($o['grupo_ordenes'], 'es_liberacion'));
        $this->assertSame(1, OrdenReparacion::distinct()->count('cliente_id'));
        $this->assertSame(1, OrdenReparacion::distinct()->count('grupo'));
        $this->getJson('/api/ordenes')->assertJsonPath('data.0.grupo_total', 3);

        // el ticket lleva los 3 y el total es de todos (1000 + 400 + 600)
        $ticket = rawurldecode($o['enlaces']['whatsapp_ticket']);
        $this->assertStringContainsString('Samsung A15', $ticket);
        $this->assertStringContainsString('Motorola G24', $ticket);
        $this->assertStringContainsString('$2,000.00', $ticket);
        $this->getJson("/api/ordenes/{$o['id']}/recibo")->assertOk()->assertJsonCount(3, 'grupo');

        // un abono a toda la orden va llenando lo de cada teléfono; liquidar "todo" cierra los 3
        $this->postJson("/api/ordenes/{$o['id']}/accion", ['accion' => 'abono', 'monto' => 1200, 'todo' => true])->assertOk();
        $this->assertEquals([1000.0, 200.0, 0.0], OrdenReparacion::orderBy('folio')->pluck('pagado')->map(fn ($p) => (float) $p)->all());
        $this->postJson("/api/ordenes/{$o['id']}/accion", ['accion' => 'liquidar', 'todo' => true])->assertOk();
        $this->assertSame(0.0, (float) OrdenReparacion::get()->sum('saldo'));

        // entregar uno solo, o todos los que falten
        $segundo = $o['grupo_ordenes'][1]['id'];
        $this->postJson("/api/ordenes/{$segundo}/accion", ['accion' => 'entregar'])->assertOk();
        $this->assertSame(1, OrdenReparacion::whereNotNull('fecha_entrega_real')->count());
        $this->postJson("/api/ordenes/{$o['id']}/accion", ['accion' => 'entregar', 'todo' => true])->assertOk()
            ->assertJsonPath('message', 'Folios 1, 3: entregados.');
        $this->assertSame(3, OrdenReparacion::whereNotNull('fecha_entrega_real')->count());

        // la liberación también se entrega, y su estatus (Rechazado) se queda
        $tercero = $o['grupo_ordenes'][2]['id'];
        $this->postJson("/api/ordenes/{$tercero}/accion", ['accion' => 'estatus', 'estado' => 'rechazado', 'motivo' => 'Sin servidor'])
            ->assertOk()->assertJsonPath('orden.entregado', true)->assertJsonPath('orden.estado', 'rechazado');

        // si falta la falla de un teléfono agregado, no se guarda nada
        $this->postJson('/api/ordenes', [
            'cliente_nuevo' => ['nombre' => 'Ana', 'telefono' => '5511112222'],
            'equipo_nuevo' => ['tipo' => 'celular', 'marca' => 'Apple', 'modelo' => 'iPhone 11'],
            'falla_reportada' => 'Pantalla',
            'otros' => [['marca' => 'Xiaomi', 'modelo' => 'Redmi 13']],
        ])->assertUnprocessable()->assertJsonValidationErrors('otros.0.falla_reportada');
        $this->assertSame(3, OrdenReparacion::count());
    }

    public function test_costos_internos_y_ganancia_solo_los_ve_el_dueno(): void
    {
        // el administrador captura refacción y mano de obra y ve la ganancia
        $o = $this->ordenNueva(['costo_refaccion' => 450, 'costo_mano_obra' => 150]);
        $this->assertEquals(450, $o['costo_refaccion']);
        $this->assertEquals(400.0, $o['ganancia'], '1000 cobrado - 450 refacción - 150 mano de obra');

        // al editar cambia la ganancia; si no quedó, no entra nada y es pérdida
        $this->putJson("/api/ordenes/{$o['id']}", [
            'falla_reportada' => 'Pantalla rota', 'estado' => 'no_quedo', 'motivo_rechazo' => 'Placa dañada', 'costo_refaccion' => 450, 'costo_mano_obra' => 0,
        ])->assertOk()->assertJsonPath('ganancia', -450);

        // el técnico no los ve en la ficha, ni en la lista, ni puede cambiarlos
        $tecnico = $this->usuario($this->tallerA, 'Tecnico');
        $this->comoTaller($tecnico);
        $ficha = $this->getJson("/api/ordenes/{$o['id']}")->assertOk()->json();
        $this->assertArrayNotHasKey('costo_refaccion', $ficha);
        $this->assertArrayNotHasKey('costo_mano_obra', $ficha);
        $this->assertArrayNotHasKey('ganancia', $ficha);
        $this->assertArrayNotHasKey('costo_refaccion', $this->getJson('/api/ordenes')->json('data.0'));

        $this->putJson("/api/ordenes/{$o['id']}", [
            'falla_reportada' => 'Pantalla rota', 'estado' => 'reparado', 'costo_refaccion' => 1, 'costo_mano_obra' => 1,
        ])->assertOk();
        $this->assertEquals(450.0, (float) OrdenReparacion::find($o['id'])->costo_refaccion, 'El técnico no cambia los costos');

        // el empleado tampoco los tiene por su rol
        $this->assertFalse($this->usuario($this->tallerA, 'Empleado')->can('ordenes.ver_costos'));
    }

    public function test_refacciones_del_inventario_y_compradas_fuera_suman_el_costo(): void
    {
        $pantalla = $this->productoDe($this->adminA, hay: 5, costo: 300);
        $hay = fn () => (int) DB::table('existencias')->where('producto_id', $pantalla->id)->sum('cantidad');
        $o = $this->ordenNueva(['costo_refaccion' => 999]);
        $id = $o['id'];

        // del inventario: descuenta las piezas y toma el costo del producto (la suma reemplaza lo capturado a mano)
        $r = $this->postJson("/api/ordenes/{$id}/refacciones", ['producto_id' => $pantalla->id, 'cantidad' => 2])->assertOk();
        $this->assertSame(3, $hay());
        $r->assertJsonPath('orden.costo_refaccion', '600.00')->assertJsonPath('orden.ganancia', 400)
            ->assertJsonPath('orden.refacciones.0.descripcion', 'Mica')->assertJsonPath('orden.refacciones.0.del_inventario', true);
        $this->assertSame('REPARACIÓN', DB::table('movimientos')->where('producto_id', $pantalla->id)->latest('id')->value('tipo'));

        // comprada fuera: nombre y costo, sin tocar el inventario
        $r = $this->postJson("/api/ordenes/{$id}/refacciones", ['descripcion' => 'Flex comprado en la plaza', 'cantidad' => 1, 'costo_unitario' => 150])
            ->assertOk()->assertJsonPath('orden.costo_refaccion', '750.00');
        $this->assertSame(3, $hay());

        // si no alcanza no se agrega; y sin nombre ni producto tampoco
        $this->postJson("/api/ordenes/{$id}/refacciones", ['producto_id' => $pantalla->id, 'cantidad' => 10])->assertUnprocessable();
        $this->postJson("/api/ordenes/{$id}/refacciones", ['cantidad' => 1])->assertUnprocessable()->assertJsonValidationErrors('descripcion');
        $this->assertSame(3, $hay());

        // con refacciones en la lista, el costo de refacción no se captura a mano
        $this->putJson("/api/ordenes/{$id}", ['falla_reportada' => 'Pantalla rota', 'estado' => 'en_reparacion', 'costo_refaccion' => 1])->assertOk();
        $this->assertEquals(750.0, (float) OrdenReparacion::find($id)->costo_refaccion);

        // el técnico ve la lista y agrega piezas, pero no ve costos ni puede ponerlos
        $tecnico = $this->usuario($this->tallerA, 'Tecnico');
        $this->comoTaller($tecnico);
        $ficha = $this->getJson("/api/ordenes/{$id}")->assertOk()->json();
        $this->assertCount(2, $ficha['refacciones']);
        $this->assertArrayNotHasKey('costo_unitario', $ficha['refacciones'][0]);
        $this->assertArrayNotHasKey('costo', $this->getJson('/api/ordenes-refacciones/productos?q=mic')->assertOk()->json('0'));
        $this->postJson("/api/ordenes/{$id}/refacciones", ['descripcion' => 'Tornillos', 'cantidad' => 1, 'costo_unitario' => 9999])->assertOk();
        $this->assertEquals(750.0, (float) OrdenReparacion::find($id)->costo_refaccion, 'Sin permiso de costos, la pieza de fuera va en $0');

        // otro taller no puede tocar la orden
        $this->comoTaller($this->adminB);
        $this->postJson("/api/ordenes/{$id}/refacciones", ['descripcion' => 'X', 'cantidad' => 1])->assertNotFound();

        // al quitar la del inventario, la pieza regresa y el costo baja
        $this->comoTaller($this->adminA);
        $delInventario = $ficha['refacciones'][0]['id'];
        $this->deleteJson("/api/ordenes/{$id}/refacciones/{$delInventario}")->assertOk()->assertJsonPath('orden.costo_refaccion', '150.00');
        $this->assertSame(5, $hay(), 'Al quitarla regresa la pieza');

        // al eliminar la orden, las piezas del inventario que usaba también regresan
        $this->postJson("/api/ordenes/{$id}/refacciones", ['producto_id' => $pantalla->id, 'cantidad' => 1])->assertOk();
        $this->assertSame(4, $hay());
        $this->deleteJson("/api/ordenes/{$id}")->assertNoContent();
        $this->assertSame(5, $hay(), 'Regresan aunque antes en la lista haya piezas compradas fuera');
        $this->assertSame(0, DB::table('orden_refacciones')->count());
    }

    public function test_mano_externa_resta_de_la_ganancia_y_entra_al_corte(): void
    {
        $o = $this->ordenNueva(['costo_refaccion' => 300, 'costo_mano_obra' => 100, 'costo_mano_externa' => 250,
            'mano_externa_detalle' => 'Reballing con Juan']);
        $this->assertEquals(350.0, $o['ganancia'], '1000 - 300 - 100 - 250');
        $this->assertSame('Reballing con Juan', $o['mano_externa_detalle']);

        $this->postJson("/api/ordenes/{$o['id']}/accion", ['accion' => 'estatus', 'estado' => 'reparado'])->assertOk();
        $g = $this->getJson('/api/cortes?fecha='.today()->toDateString())->json('ganancia.reparaciones');
        $this->assertEquals(250, $g['mano_externa']);
        $this->assertEquals(1000, $g['cobrado']);
        $this->assertEquals(350, $g['ganancia']);

        // es un costo interno: el técnico no lo ve
        $this->comoTaller($this->usuario($this->tallerA, 'Tecnico'));
        $ficha = $this->getJson("/api/ordenes/{$o['id']}")->json();
        $this->assertArrayNotHasKey('costo_mano_externa', $ficha);
        $this->assertArrayNotHasKey('mano_externa_detalle', $ficha);
    }

    public function test_se_cuentan_las_veces_que_el_cliente_consulta_su_estatus(): void
    {
        $o = $this->ordenNueva();
        $this->assertSame(0, $this->getJson("/api/ordenes/{$o['id']}")->json('consultas_cliente'));
        $actualizada = DB::table('ordenes_reparacion')->where('id', $o['id'])->value('updated_at');

        $this->getJson("/api/publico/orden/{$o['token']}")->assertOk()->assertJsonMissingPath('consultas_cliente');
        $this->getJson("/api/publico/orden/{$o['token']}")->assertOk();
        $this->getJson('/api/consulta/'.$o['numero_orden'])->assertOk();
        $this->getJson('/api/publico/orden/'.str_repeat('x', 32))->assertNotFound();

        $this->comoTaller($this->adminA);
        $ficha = $this->getJson("/api/ordenes/{$o['id']}")->json();
        $this->assertSame(3, $ficha['consultas_cliente']);
        $this->assertNotNull($ficha['ultima_consulta_at']);
        $this->assertSame(3, $this->getJson('/api/ordenes')->json('data.0.consultas_cliente'));
        $this->assertSame($actualizada, DB::table('ordenes_reparacion')->where('id', $o['id'])->value('updated_at'),
            'Contar la consulta no cambia la fecha de actualizado');
    }

    public function test_al_editar_una_liberacion_se_valida_el_estatus_y_el_motivo(): void
    {
        $o = $this->ordenNueva(['bloqueos' => ['mdm']]);
        $base = ['falla_reportada' => 'MDM Telcel', 'bloqueos' => ['mdm']];

        $this->putJson("/api/ordenes/{$o['id']}", $base + ['estado' => 'diagnostico'])->assertUnprocessable()->assertJsonValidationErrors('estado');
        $this->putJson("/api/ordenes/{$o['id']}", $base + ['estado' => 'rechazado'])->assertUnprocessable()->assertJsonValidationErrors('motivo_rechazo');
        $this->putJson("/api/ordenes/{$o['id']}", $base + ['estado' => 'rechazado', 'motivo_rechazo' => 'Sin servidor'])->assertOk()
            ->assertJsonPath('motivo_rechazo', 'Sin servidor');

        // quitarle los bloqueos la vuelve reparación normal: ya no acepta "rechazado"
        $this->putJson("/api/ordenes/{$o['id']}", ['falla_reportada' => 'MDM Telcel', 'bloqueos' => [], 'estado' => 'rechazado', 'motivo_rechazo' => 'x'])
            ->assertUnprocessable()->assertJsonValidationErrors('estado');
        // al pasar a "No quedó" se pide su motivo; al salir de ahí se borra
        $this->putJson("/api/ordenes/{$o['id']}", ['falla_reportada' => 'MDM Telcel', 'bloqueos' => [], 'estado' => 'no_quedo'])
            ->assertUnprocessable()->assertJsonValidationErrors('motivo_rechazo');
        $this->putJson("/api/ordenes/{$o['id']}", ['falla_reportada' => 'MDM Telcel', 'bloqueos' => [], 'estado' => 'no_quedo', 'motivo_rechazo' => 'Sin servidor'])
            ->assertOk()->assertJsonPath('motivo_rechazo', 'Sin servidor');
        $this->putJson("/api/ordenes/{$o['id']}", ['falla_reportada' => 'MDM Telcel', 'bloqueos' => [], 'estado' => 'reparado'])->assertOk()
            ->assertJsonPath('motivo_rechazo', null);
    }

    public function test_editar_no_cambia_lo_pagado_sin_pasar_por_la_caja(): void
    {
        $o = $this->ordenNueva();
        $this->putJson("/api/ordenes/{$o['id']}", [
            'estado' => 'diagnostico', 'falla_reportada' => 'Otra', 'anticipo' => 999, 'costo_final' => 1200, 'bloqueo_tipo' => 'pin', 'bloqueo_valor' => '1234',
        ])->assertOk();
        $orden = OrdenReparacion::find($o['id']);
        $this->assertEquals(0.0, (float) $orden->pagado, 'Ni el anticipo ni editar cambian lo pagado');
        $this->assertEquals(1200.0, $orden->saldo);
    }

    public function test_consulta_publica_respeta_la_visibilidad_y_nunca_expone_secretos(): void
    {
        $o = $this->ordenNueva(['notas' => 'NOTA-SECRETA', 'notas_cliente' => 'Lleva mica', 'visibilidad' => ['motivo', 'diagnostico']]);
        auth()->forgetGuards();
        $this->app['auth']->forgetGuards();

        $this->flushHeaders();
        $sinDigitos = $this->getJson("/api/consulta/{$o['numero_orden']}")->assertOk();
        $this->assertFalse($sinDigitos->json('verificado'));
        $this->assertNull($sinDigitos->json('motivo'));

        $mal = $this->getJson("/api/consulta/{$o['numero_orden']}?telefono=0000")->assertOk();
        $this->assertFalse($mal->json('verificado'));

        $bien = $this->getJson("/api/consulta/{$o['numero_orden']}?telefono=5678")->assertOk();
        $this->assertTrue($bien->json('verificado'));
        $this->assertSame('Pantalla rota', $bien->json('motivo'));
        $this->assertSame('Lleva mica', $bien->json('notas_cliente'));
        $this->assertNull($bien->json('costos'), 'Costos no está permitido en esta orden');

        $enlace = $this->getJson("/api/publico/orden/{$o['token']}")->assertOk();
        $this->assertTrue($enlace->json('verificado'));
        $this->assertSame('Pantalla rota', $enlace->json('motivo'));
        foreach ([$bien, $enlace] as $r) {
            $json = $r->getContent();
            $this->assertStringNotContainsString('NOTA-SECRETA', $json);
            $this->assertStringNotContainsString('1234', $json);
            $this->assertStringNotContainsString('bloqueo', $json);
        }

        $this->getJson('/api/publico/orden/token-inventado')->assertNotFound();
    }

    public function test_pdf_de_orden_y_venta_con_enlace_publico(): void
    {
        $o = $this->ordenNueva();
        $p = $this->productoDe($this->adminA);
        $this->abrirCaja();
        $v = Venta::find($this->postJson('/api/ventas', ['lineas' => [['producto_id' => $p->id, 'cantidad' => 1, 'precio' => 100]], 'metodo' => 'EFECTIVO'])->json('venta.id'));

        $this->app['auth']->forgetGuards();
        foreach (["/api/orden/{$o['token']}/pdf", "/api/venta/{$v->token}/pdf"] as $url) {
            $r = $this->get($url)->assertOk();
            $this->assertStringContainsString('application/pdf', $r->headers->get('content-type'));
            $this->assertStringStartsWith('%PDF', $r->getContent());
        }
        $this->get('/api/orden/inventado/pdf')->assertNotFound();
    }

    public function test_registro_crea_taller_con_prueba_y_administrador(): void
    {
        $this->app['auth']->forgetGuards();
        $r = $this->postJson('/api/registro', [
            'taller' => 'Mi Taller', 'name' => 'Lupe', 'email' => 'lupe@test.mx', 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertCreated();
        $u = User::where('email', 'lupe@test.mx')->first();
        $this->assertTrue($u->hasRole('Administrador'));
        $this->assertSame('prueba', $u->taller->estado);
        $this->assertSame('Matriz', Sucursal::withoutGlobalScopes()->where('taller_id', $u->taller_id)->value('nombre'));
        $this->assertTrue($r->json('user.taller.vigente'));
    }

    public function test_el_panel_solo_entrega_las_graficas_que_el_usuario_puede_ver(): void
    {
        $this->telefonoDe($this->adminA);
        $tecnico = $this->usuario($this->tallerA, 'Tecnico');

        // sin permisos: el periodo, y ninguna gráfica
        $this->comoTaller($tecnico);
        $r = $this->getJson('/api/panel')->assertOk();
        foreach (['ingresos', 'ventas', 'reparaciones', 'telefonos', 'cobranza', 'usuarios'] as $grafica) {
            $r->assertJsonMissingPath($grafica);
        }

        // con una gráfica asignada: esa y nada más
        $tecnico->givePermissionTo('panel.telefonos');
        $this->comoTaller($tecnico);
        $this->getJson('/api/panel')->assertOk()
            ->assertJsonPath('telefonos.en_taller', 1)
            ->assertJsonMissingPath('ingresos')
            ->assertJsonMissingPath('cobranza')
            ->assertJsonMissingPath('usuarios');

        // ver la gráfica de reparaciones no deja ver cuántas dio de alta cada compañero
        $tecnico->givePermissionTo('panel.reparaciones');
        $this->comoTaller($tecnico);
        $this->getJson('/api/panel')->assertOk()->assertJsonPath('reparaciones.abiertas', 0)->assertJsonMissingPath('usuarios');

        // el administrador las ve todas por su rol
        $this->comoTaller($this->adminA);
        $this->getJson('/api/panel')->assertOk()
            ->assertJsonStructure(['ingresos', 'ventas', 'reparaciones', 'telefonos', 'cobranza', 'usuarios']);

        $this->getJson('/api/panel?dias=12')->assertStatus(422);
    }

    public function test_el_panel_suma_bien_y_no_mezcla_talleres(): void
    {
        $hoy = now()->toDateString();
        $this->telefonoDe($this->adminA, ['fecha_recibido' => $hoy, 'total' => 500, 'pagado' => 100]);
        $this->telefonoDe($this->adminB, ['fecha_recibido' => $hoy, 'total' => 9000, 'pagado' => 1000, 'locatario' => 'De otro taller']);

        $this->comoTaller($this->adminA);
        $r = $this->getJson('/api/panel?dias=7')->assertOk();

        $this->assertCount(7, $r->json('fechas'));
        $this->assertSame($hoy, $r->json('fechas.6'));
        $this->assertEquals(100, $r->json('ingresos.total_cobrado'));
        $this->assertEquals(100, $r->json('ingresos.cobrado.6'));
        $this->assertEquals(0, $r->json('ingresos.cobrado.0'));
        $this->assertEquals(1, $r->json('telefonos.recibidos.6'));
        $this->assertEquals(400, $r->json('cobranza.total'));
        $this->assertSame('DON PEPE', mb_strtoupper($r->json('cobranza.locatarios.0.nombre')));
        $this->assertCount(1, $r->json('cobranza.locatarios'));
    }

    public function test_el_panel_grafica_reparaciones_por_usuario_y_cliente_con_entregadas(): void
    {
        $a = $this->ordenNueva();
        $this->ordenNueva();
        $this->postJson("/api/ordenes/{$a['id']}/accion", ['accion' => 'entregar'])->assertOk();

        $r = $this->getJson('/api/panel?dias=7')->assertOk();
        $this->assertEquals(2, $r->json('reparaciones.recibidas_dias.6'));
        $this->assertEquals(1, $r->json('reparaciones.entregadas_dias.6'));
        $this->assertSame($this->adminA->name, $r->json('usuarios.por_usuario.0.nombre'));
        $this->assertEquals(2, $r->json('usuarios.por_usuario.0.valor'));
        $this->assertEquals(1, $r->json('usuarios.por_usuario.0.parte'));
        $this->assertCount(1, $r->json('usuarios.por_usuario'));

        // otro taller no ve nada de esto
        $this->comoTaller($this->adminB);
        $this->getJson('/api/panel?dias=7')->assertOk()->assertJsonCount(0, 'usuarios.por_usuario');
    }

    public function test_las_ventas_del_panel_no_cuentan_canceladas_ni_otro_taller(): void
    {
        $producto = $this->productoDe($this->adminA);
        $this->comoTaller($this->adminA);
        $this->abrirCaja();
        $vender = fn () => $this->postJson('/api/ventas', [
            'tipo' => 'CLIENTE', 'metodo' => 'EFECTIVO', 'lineas' => [['producto_id' => $producto->id, 'cantidad' => 2, 'precio' => 100]],
        ])->assertCreated();
        $primera = $vender();
        $vender();
        $this->assertSame(1, Venta::withoutGlobalScopes()->where('id', $primera->json('venta.id'))->update(['estatus' => Venta::CANCELADA]));

        $this->comoTaller($this->adminA);
        $r = $this->getJson('/api/panel')->assertOk();
        $this->assertSame(1, $r->json('ventas.numero'));
        $this->assertEquals(200, $r->json('ventas.total'));
        $this->assertSame(2, $r->json('ventas.productos.0.valor'));

        $this->comoTaller($this->adminB);
        $this->assertSame([], $this->getJson('/api/panel')->json('ventas.productos'));
    }

    public function test_las_graficas_se_eligen_por_usuario(): void
    {
        $this->comoTaller($this->adminA);
        $datos = ['name' => 'Lupe', 'email' => 'lupe@taller.mx', 'password' => 'password123', 'roles' => ['Recepcionista']];

        $id = $this->postJson('/api/usuarios', $datos + ['panel' => ['panel.telefonos', 'panel.ingresos']])->assertCreated()->json('id');
        $lupe = User::findOrFail($id);
        $this->assertTrue($lupe->can('panel.ingresos'));
        $this->assertFalse($lupe->can('panel.ventas'));

        // la lista dice cuáles tiene, para marcarlas al editar
        $fila = collect($this->getJson('/api/usuarios')->assertOk()->json('data'))->firstWhere('id', $id);
        $this->assertEqualsCanonicalizing(['panel.telefonos', 'panel.ingresos'], $fila['panel']);
        $this->assertArrayNotHasKey('permissions', $fila);

        // quitarle una no toca sus otros permisos
        $datos = ['name' => 'Lupe', 'email' => 'lupe@taller.mx', 'roles' => ['Recepcionista']];
        $this->putJson("/api/usuarios/{$id}", $datos + ['panel' => ['panel.telefonos']])->assertOk();
        $lupe = User::findOrFail($id);
        $this->assertFalse($lupe->can('panel.ingresos'));
        $this->assertTrue($lupe->can('panel.telefonos'));
        $this->assertTrue($lupe->can('clientes.ver'));

        // no mandar la lista no cambia nada
        $this->putJson("/api/usuarios/{$id}", $datos)->assertOk();
        $this->assertTrue(User::findOrFail($id)->can('panel.telefonos'));

        // solo se aceptan gráficas, no otros permisos
        $this->putJson("/api/usuarios/{$id}", $datos + ['panel' => ['usuarios.eliminar']])->assertStatus(422);
        $this->assertFalse(User::findOrFail($id)->can('usuarios.eliminar'));

        // nadie da una gráfica que él mismo no puede ver
        $encargado = $this->usuario($this->tallerA, 'Recepcionista');
        $encargado->givePermissionTo(['usuarios.editar', 'panel.telefonos']);
        $this->comoTaller($encargado);
        $this->putJson("/api/usuarios/{$encargado->id}", ['name' => $encargado->name, 'email' => $encargado->email, 'roles' => ['Recepcionista'], 'panel' => ['panel.telefonos', 'panel.ingresos']])->assertOk();
        $this->assertFalse(User::findOrFail($encargado->id)->can('panel.ingresos'));

        // y otro taller no puede tocarlo
        $this->comoTaller($this->adminB);
        $this->putJson("/api/usuarios/{$id}", $datos + ['panel' => ['panel.ventas']])->assertNotFound();
    }

    public function test_ver_costos_se_da_a_una_persona_sin_cambiarle_el_rol(): void
    {
        $this->comoTaller($this->adminA);
        $datos = ['name' => 'Lupe', 'email' => 'lupe@taller.mx', 'password' => 'password123', 'roles' => ['Tecnico']];
        $id = $this->postJson('/api/usuarios', $datos + ['ver_costos' => true])->assertCreated()->json('id');
        $this->assertTrue(User::findOrFail($id)->can('ordenes.ver_costos'));
        $fila = collect($this->getJson('/api/usuarios')->json('data'))->firstWhere('id', $id);
        $this->assertTrue($fila['ver_costos']);

        // quitárselo; no mandarlo no cambia nada
        unset($datos['password']);
        $this->putJson("/api/usuarios/{$id}", $datos + ['ver_costos' => false])->assertOk();
        $this->assertFalse(User::findOrFail($id)->can('ordenes.ver_costos'));
        $this->putJson("/api/usuarios/{$id}", $datos + ['ver_costos' => true])->assertOk();
        $this->putJson("/api/usuarios/{$id}", $datos)->assertOk();
        $this->assertTrue(User::findOrFail($id)->can('ordenes.ver_costos'));

        // quien no ve costos no los puede dar
        $encargado = $this->usuario($this->tallerA, 'Recepcionista');
        $encargado->givePermissionTo('usuarios.editar');
        $this->comoTaller($encargado);
        $this->putJson("/api/usuarios/{$encargado->id}", ['name' => $encargado->name, 'email' => $encargado->email, 'roles' => ['Recepcionista'], 'ver_costos' => true])->assertOk();
        $this->assertFalse(User::findOrFail($encargado->id)->can('ordenes.ver_costos'));
    }

    public function test_preparar_produccion_bloquea_cuentas_de_prueba_y_cierra_sesiones(): void
    {
        $prueba = User::factory()->create(['taller_id' => $this->tallerA->id, 'email' => 'admin@tallercelulares.test', 'password' => 'password']);
        $real = User::factory()->create(['taller_id' => $this->tallerA->id, 'email' => 'dueno@taller.mx', 'password' => 'password']);
        $real->createToken('otra-pc');

        $this->artisan('app:preparar-produccion')->assertSuccessful();

        $this->postJson('/api/login', ['email' => $prueba->email, 'password' => 'password'])->assertStatus(422);
        $this->postJson('/api/login', ['email' => $real->email, 'password' => 'password'])->assertOk();
        $this->assertSame(1, DB::table('personal_access_tokens')->count());   // solo el login recién hecho
    }

    public function test_el_respaldo_del_taller_solo_lleva_sus_datos_y_sin_contrasenas(): void
    {
        $this->telefonoDe($this->adminA);
        $this->telefonoDe($this->adminB, ['modelo' => 'DE-OTRO-TALLER']);

        $ruta = \App\Support\Respaldo::crear($this->tallerA->id);
        $contenido = gzdecode(file_get_contents($ruta));
        unlink($ruta);

        $datos = json_decode($contenido, true);
        $this->assertCount(1, $datos['tablas']['telefonos']);
        $this->assertStringNotContainsString('DE-OTRO-TALLER', $contenido);
        $this->assertArrayNotHasKey('password', $datos['tablas']['users'][0]);
    }

    // ---------------------------------------------------------------- app de Android

    public function test_la_app_sube_fotos_directo_a_una_orden_guardada_solo_del_mismo_taller(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->comoTaller($this->adminA);
        $orden = $this->postJson('/api/ordenes', [
            'cliente_nuevo' => ['nombre' => 'Ana', 'telefono' => '5512345678'],
            'equipo_nuevo' => ['tipo' => 'celular', 'marca' => 'Apple', 'modelo' => 'iPhone 13'],
            'falla_reportada' => 'Pantalla',
        ])->assertCreated();
        $id = $orden->json('id');

        $foto = \Illuminate\Http\UploadedFile::fake()->image('foto.jpg', 800, 600);
        $this->post('/api/fotos', ['archivo' => $foto, 'categoria' => 'proceso', 'orden_id' => $id], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('orden_reparacion_id', $id);
        $this->getJson("/api/ordenes/{$id}")->assertOk()->assertJsonCount(1, 'fotos');

        // otro taller no puede colgarle fotos a esa orden
        $this->comoTaller($this->adminB);
        $this->post('/api/fotos', ['archivo' => \Illuminate\Http\UploadedFile::fake()->image('x.jpg'), 'categoria' => 'antes', 'orden_id' => $id], ['Accept' => 'application/json'])
            ->assertNotFound();

        // sin lote ni orden no se acepta
        $this->comoTaller($this->adminA);
        $this->post('/api/fotos', ['archivo' => \Illuminate\Http\UploadedFile::fake()->image('y.jpg'), 'categoria' => 'antes'], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_referidos_el_taller_que_recomienda_gana_su_porcentaje_de_cada_pago(): void
    {
        // A recomienda: el nuevo taller se registra con su enlace
        $codigo = $this->tallerA->fresh()->codigo_referido;
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{6}$/', $codigo);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/registro', [
            'taller' => 'Recomendado', 'name' => 'Lalo', 'email' => 'lalo@test.mx', 'password' => 'password123', 'password_confirmation' => 'password123',
            'ref' => strtolower($codigo),
        ])->assertCreated();
        $nuevo = Taller::where('nombre', 'Recomendado')->first();
        $this->assertSame($this->tallerA->id, $nuevo->referido_por_id);
        // un código que no existe no estorba el registro
        $this->postJson('/api/registro', [
            'taller' => 'Sin padrino', 'name' => 'Memo', 'email' => 'memo@test.mx', 'password' => 'password123', 'password_confirmation' => 'password123', 'ref' => 'NOEXISTE',
        ])->assertCreated();
        $this->assertNull(Taller::where('nombre', 'Sin padrino')->value('referido_por_id'));

        // un pago en línea del recomendado: 20 % general
        $t = $nuevo->fresh();
        \App\Models\SuscripcionPago::abonar($t, 'mp-1', 'mensual', 99, 'MXN', false);
        $this->assertSame(19.8, \App\Models\SuscripcionPago::where('referencia', 'mp-1')->value('comision_importe') + 0.0);

        // el dueño del sistema activa a mano con importe; luego cambia el porcentaje general
        $dueno = $this->usuario($this->tallerB, 'Superadmin');
        $this->comoTaller($dueno);
        $this->patchJson("/api/admin/talleres/{$nuevo->id}", ['accion' => 'activar', 'meses' => 3, 'importe' => 300])
            ->assertOk()->assertJsonFragment(['message' => "Recomendado: plan activo hasta ".$nuevo->fresh()->pagado_hasta->format('d/m/Y').'. Comisión para Taller A: $60.00.']);
        $this->patchJson('/api/admin/referidos/porcentaje', ['porcentaje' => 30])->assertOk();
        $this->patchJson("/api/admin/talleres/{$nuevo->id}", ['accion' => 'activar', 'meses' => 1, 'importe' => 100])->assertOk();
        // y a A le pone 50 % especial
        $this->patchJson("/api/admin/talleres/{$this->tallerA->id}", ['accion' => 'referido', 'comision_porcentaje' => 50])->assertOk();
        $this->patchJson("/api/admin/talleres/{$nuevo->id}", ['accion' => 'activar', 'meses' => 1, 'importe' => 100])->assertOk();
        // un pago sin importe no genera comisión
        $this->patchJson("/api/admin/talleres/{$nuevo->id}", ['accion' => 'activar', 'meses' => 1])->assertOk();

        $r = $this->getJson('/api/admin/referidos')->assertOk();
        $this->assertEquals(30, $r->json('porcentaje'));
        $a = collect($r->json('recomendadores'))->firstWhere('id', $this->tallerA->id);
        $this->assertSame(['Recomendado'], array_column($a['referidos'], 'nombre'));
        $this->assertEquals([['moneda' => 'MXN', 'ganado' => 159.8, 'pagado' => 0, 'pendiente' => 159.8]], $a['totales']);
        $this->assertSame([50.0, 30.0, 20.0, 20.0], array_map('floatval', array_column($r->json('comisiones'), 'porcentaje')));

        // no pueden recomendarse en círculo ni a sí mismos
        $this->patchJson("/api/admin/talleres/{$this->tallerA->id}", ['accion' => 'referido', 'referido_por_id' => $nuevo->id])->assertStatus(422);
        $this->patchJson("/api/admin/talleres/{$this->tallerA->id}", ['accion' => 'referido', 'referido_por_id' => $this->tallerA->id])->assertStatus(422);

        // se le paga: ya no queda pendiente
        $this->postJson("/api/admin/referidos/{$this->tallerA->id}/pagar")->assertOk();
        $this->postJson("/api/admin/referidos/{$this->tallerA->id}/pagar")->assertStatus(422);
        $a = collect($this->getJson('/api/admin/referidos')->json('recomendadores'))->firstWhere('id', $this->tallerA->id);
        $this->assertEquals(0, $a['totales'][0]['pendiente']);

        // el administrador de A ve su enlace y lo ganado en Suscripción; un administrador no entra al panel
        $this->comoTaller($this->adminA);
        $s = $this->getJson('/api/suscripcion')->assertOk();
        $this->assertStringEndsWith('/registro?ref='.$codigo, $s->json('referidos.enlace'));
        $this->assertSame([1, 50.0], [$s->json('referidos.talleres'), (float) $s->json('referidos.porcentaje')]);
        $this->assertEquals(159.8, $s->json('referidos.totales.0.ganado'));
        $this->getJson('/api/admin/referidos')->assertForbidden();
    }
}
