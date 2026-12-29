<?php

namespace Tests\Feature;

use App\Models\OrdenReparacion;
use App\Models\Taller;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Cada taller ajusta sus documentos (PDF, ticket) y lo que piden sus formularios. */
class PersonalizacionTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol = 'Administrador'): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $t = Taller::create(['nombre' => 'Checkpoint', 'estado' => Taller::CORTESIA]);
        $u = User::factory()->create(['taller_id' => $t->id]);
        $u->assignRole($rol);
        Sanctum::actingAs($u);

        return $u;
    }

    private function orden(array $extra = [])
    {
        return $this->postJson('/api/ordenes', $extra + [
            'cliente_nuevo' => ['nombre' => 'Carlos', 'telefono' => '5512345678'],
            'equipo_nuevo' => ['tipo' => 'celular', 'marca' => 'Apple', 'modelo' => 'iPhone 13'],
            'falla_reportada' => 'Pantalla rota',
            'costo_estimado' => 1000,
        ]);
    }

    public function test_de_fabrica_todo_queda_como_antes(): void
    {
        $this->usuario();
        $p = $this->getJson('/api/personalizacion')->assertOk();
        $p->assertJsonPath('documentos.orden.titulo', 'Orden de pedido')
            ->assertJsonPath('documentos.orden.papel', 'carta')
            ->assertJsonPath('documentos.orden.mostrar.clausulas', true)
            ->assertJsonPath('documentos.venta.papel', 'ticket80')
            ->assertJsonPath('formularios.orden.campos.observaciones', 'visible')
            ->assertJsonPath('formularios.orden.revisiones.celular.0', ['clave' => 'bateria', 'texto' => 'Batería'])
            ->assertJsonCount(10, 'formularios.orden.revisiones.celular')
            ->assertJsonPath('formularios.orden.revisiones.laptop.2', ['clave' => 'teclado', 'texto' => 'Teclado'])
            ->assertJsonPath('formularios.orden.fisicos.laptop.3', ['clave' => 'bisagras', 'texto' => 'Bisagras'])
            ->assertJsonPath('documentos.orden.diseno', 'moderno')
            ->assertJsonPath('formularios.consola.accesorios.0', 'Control');

        // sin nada personalizado se puede crear una orden igual que siempre
        $this->orden()->assertCreated();
    }

    public function test_documentos_personalizados_y_valores_raros_se_limpian(): void
    {
        $this->usuario();
        $this->putJson('/api/personalizacion', ['documentos' => [
            'orden' => ['color' => '#1D4ED8', 'titulo' => 'Orden de servicio', 'pie' => 'Síguenos en /CheckpointXalapa', 'papel' => 'ticket80',
                'mostrar' => ['clausulas' => false, 'qr' => false]],
            'venta' => ['color' => 'rojo', 'titulo' => '', 'papel' => 'a4', 'mostrar' => ['vendedor' => false]],
            'consola' => ['papel' => 'media_carta', 'titulo' => 'Recepción de equipos', 'mostrar' => ['talon' => false]],
        ]])->assertOk();

        $p = $this->getJson('/api/personalizacion');
        $p->assertJsonPath('documentos.orden.color', '#1d4ed8')
            ->assertJsonPath('documentos.orden.papel', 'ticket80')
            ->assertJsonPath('documentos.orden.mostrar.clausulas', false)
            ->assertJsonPath('documentos.orden.mostrar.firmas', true)
            ->assertJsonPath('documentos.venta.color', '#111111')       // color no válido: el de fábrica
            ->assertJsonPath('documentos.venta.titulo', 'Venta')        // vacío: el de fábrica
            ->assertJsonPath('documentos.venta.papel', 'ticket80')      // papel que no existe para el ticket
            ->assertJsonPath('documentos.venta.mostrar.vendedor', false)
            ->assertJsonPath('documentos.consola.papel', 'media_carta');

        // el PDF sale con el papel y el título del taller
        $id = $this->orden()->assertCreated()->json('id');
        $this->get("/api/ordenes/{$id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->getJson("/api/ordenes/{$id}/recibo")->assertJsonPath('documento.titulo', 'Orden de servicio');
        $c = $this->postJson('/api/consolas', ['cliente' => 'Luis', 'servicio' => 'Limpieza'])->assertCreated()->json('recepcion.id');
        $this->get("/api/consolas/{$c}/pdf")->assertOk();

        // vista previa con lo que se está editando (sin guardar)
        $this->post('/api/personalizacion/vista-previa/orden', ['documento' => ['papel' => 'media_carta', 'color' => '#000000']])
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->postJson('/api/personalizacion/vista-previa/venta', ['documento' => []])->assertStatus(422);   // aún no hay ventas
        $this->assertSame('ticket80', $this->getJson('/api/personalizacion')->json('documentos.orden.papel'), 'La vista previa no guarda');
    }

    public function test_formulario_de_orden_con_revision_campos_propios_y_obligatorios(): void
    {
        $this->usuario();
        $this->putJson('/api/personalizacion', ['formularios' => ['orden' => [
            'campos' => ['observaciones' => 'obligatorio', 'fotos' => 'oculto', 'bloqueo' => 'obligatorio', 'equipo_imei' => 'obligatorio'],
            'revision' => [['clave' => 'bateria', 'texto' => 'Batería'], ['texto' => 'Face ID'], ['texto' => '']],
            'extras' => [
                ['etiqueta' => 'Cuenta Google', 'tipo' => 'texto', 'obligatorio' => true],
                ['etiqueta' => 'Trae respaldo', 'tipo' => 'si_no'],
                ['etiqueta' => 'Origen', 'tipo' => 'lista', 'opciones' => ['Mostrador', 'Envío']],
                ['etiqueta' => 'Lista sin opciones', 'tipo' => 'lista', 'opciones' => []],
            ],
        ]]])->assertOk();

        $f = $this->getJson('/api/personalizacion')->json('formularios.orden');
        $this->assertSame('obligatorio', $f['campos']['observaciones']);
        $this->assertSame('visible', $f['campos']['bloqueo'], 'El bloqueo no se puede hacer obligatorio');
        $this->assertSame('oculto', $f['campos']['fotos']);
        $this->assertSame([['clave' => 'bateria', 'texto' => 'Batería'], ['clave' => 'face_id', 'texto' => 'Face ID']], $f['revisiones']['celular']);
        $this->assertSame(['x_cuenta_google', 'x_trae_respaldo', 'x_origen', 'x_lista_sin_opciones'], array_column($f['extras'], 'clave'));
        $this->assertSame('texto', $f['extras'][3]['tipo'], 'Una lista sin opciones queda como texto');

        // lo obligatorio se pide al guardar
        $this->orden()->assertJsonValidationErrors(['observaciones', 'equipo_nuevo.imei', 'extras.x_cuenta_google']);
        $this->orden(['observaciones' => 'Golpe en esquina', 'equipo_nuevo' => ['tipo' => 'celular', 'marca' => 'Apple', 'modelo' => 'iPhone 13', 'imei' => '35391211'],
            'extras' => ['x_cuenta_google' => 'a@b.com', 'x_origen' => 'Otro']])->assertJsonValidationErrors('extras.x_origen');

        $o = $this->orden([
            'observaciones' => 'Golpe en esquina',
            'equipo_nuevo' => ['tipo' => 'celular', 'marca' => 'Apple', 'modelo' => 'iPhone 13', 'imei' => '35391211'],
            'revision' => ['bateria' => 'si', 'face_id' => 'no', 'chip' => 'si'],
            'extras' => ['x_cuenta_google' => 'a@b.com', 'x_trae_respaldo' => false, 'x_origen' => 'Envío', 'x_inventado' => 'no'],
        ])->assertCreated()->json();
        $this->assertSame(['bateria' => 'si', 'face_id' => 'no'], $o['revision'], 'Solo los puntos del taller');
        $this->assertSame(['x_cuenta_google' => 'a@b.com', 'x_trae_respaldo' => false, 'x_origen' => 'Envío'], $o['extras']);

        // los campos propios salen en la nota impresa y la revisión con los puntos del taller
        $recibo = $this->getJson("/api/ordenes/{$o['id']}/recibo");
        $recibo->assertJsonPath('revision_campos', ['bateria' => 'Batería', 'face_id' => 'Face ID']);
        $this->assertContains(['Cuenta Google', 'a@b.com'], $recibo->json('extras'));
        $this->assertContains(['Trae respaldo', 'No'], $recibo->json('extras'));
        $this->get("/api/ordenes/{$o['id']}/pdf")->assertOk();
        $this->assertStringContainsString(rawurlencode('Face ID No'), $o['enlaces']['whatsapp_ticket']);
    }

    public function test_una_laptop_se_revisa_distinto_que_un_telefono(): void
    {
        $this->usuario();
        // el taller agrega un punto propio a la revisión de laptops
        $rev = $this->getJson('/api/personalizacion')->json('formularios.orden.revisiones.laptop');
        $rev[] = ['texto' => 'Enciende el ventilador'];
        $this->putJson('/api/personalizacion', ['formularios' => ['orden' => ['revisiones' => ['laptop' => $rev]]]])->assertOk();
        $p = $this->getJson('/api/personalizacion')->json('formularios.orden');
        $this->assertSame('enciende_el_ventilador', end($p['revisiones']['laptop'])['clave']);
        $this->assertCount(10, $p['revisiones']['celular'], 'Los demás tipos no cambian');

        $o = $this->orden([
            'equipo_nuevo' => ['tipo' => 'laptop', 'marca' => 'HP', 'modelo' => 'Pavilion 15'],
            'falla_reportada' => 'No enciende',
            'revision' => ['teclado' => 'si', 'bisagras' => 'no', 'enciende_el_ventilador' => 'no', 'inventado' => 'si'],
            'estado_fisico' => ['bisagras' => 'danado', 'pantalla' => 'roto'],
        ])->assertCreated()->json();
        $this->assertSame(['teclado' => 'si', 'bisagras' => 'no', 'enciende_el_ventilador' => 'no'], $o['revision']);

        $recibo = $this->getJson("/api/ordenes/{$o['id']}/recibo")->assertOk();
        $this->assertArrayHasKey('touchpad', $recibo->json('revision_campos'));
        $this->assertArrayNotHasKey('chip', $recibo->json('revision_campos'), 'Una laptop no lleva chip');
        $this->assertSame('Bisagras', $recibo->json('fisico_campos.bisagras'));

        // nota moderna, clásica y en ticket
        $this->get("/api/ordenes/{$o['id']}/pdf")->assertOk();
        $this->post('/api/personalizacion/vista-previa/orden', ['documento' => ['diseno' => 'clasico']])->assertOk();
        $this->post('/api/personalizacion/vista-previa/orden', ['documento' => ['papel' => 'ticket80']])->assertOk();
        $this->assertStringContainsString(rawurlencode('Teclado Sí'), $o['enlaces']['whatsapp_ticket']);
    }

    public function test_formulario_de_consolas_y_mensaje_sin_renglones_vacios(): void
    {
        $this->usuario();
        $this->putJson('/api/personalizacion', ['formularios' => ['consola' => [
            'campos' => ['serie' => 'obligatorio', 'garantia' => 'oculto'],
            'accesorios' => ['Control', ' Funda ', 'Control', ''],
            'extras' => [['etiqueta' => 'Juegos instalados', 'tipo' => 'numero', 'obligatorio' => true]],
        ]]])->assertOk();
        $this->assertSame(['Control', 'Funda'], $this->getJson('/api/personalizacion')->json('formularios.consola.accesorios'));

        $this->postJson('/api/consolas', ['cliente' => 'Luis', 'servicio' => 'Limpieza'])->assertJsonValidationErrors(['serie', 'extras.x_juegos_instalados']);
        $this->postJson('/api/consolas', ['cliente' => 'Luis', 'servicio' => 'Limpieza', 'serie' => 'A1', 'extras' => ['x_juegos_instalados' => 'muchos']])
            ->assertJsonValidationErrors('extras.x_juegos_instalados');
        $r = $this->postJson('/api/consolas', ['cliente' => 'Luis', 'telefono' => '2281234567', 'servicio' => 'Limpieza', 'serie' => 'A1',
            'extras' => ['x_juegos_instalados' => '12']])->assertCreated();
        $r->assertJsonPath('recepcion.extras.x_juegos_instalados', 12);

        // sin modelo ni monto: esos renglones no van en el WhatsApp
        $wa = $r->json('recepcion.whatsapp');
        $texto = rawurldecode(substr($wa, strpos($wa, '=') + 1));
        $this->assertStringContainsString('*No. de serie:* A1', $texto);
        $this->assertStringNotContainsString('*Consola:*', $texto);
        $this->assertStringNotContainsString('*Monto:*', $texto);
        $this->assertStringNotContainsString('{', $texto);
    }

    public function test_ticket_de_venta_angosto_y_sin_vendedor(): void
    {
        $this->usuario();
        $p = $this->postJson('/api/inventario', ['nombre' => 'Mica', 'categoria' => 'Micas', 'costo' => 60, 'precio' => 100, 'minimo' => 1, 'existencia_inicial' => 5])
            ->assertCreated()->json('producto.id');
        $this->abrirCaja();
        $id = $this->postJson('/api/ventas', ['lineas' => [['producto_id' => $p, 'cantidad' => 1, 'precio' => 100]], 'metodo' => 'EFECTIVO', 'recibido' => 100])
            ->assertCreated()->json('venta.id');

        $this->putJson('/api/personalizacion', ['documentos' => ['venta' => ['papel' => 'ticket58', 'titulo' => 'Nota', 'mostrar' => ['vendedor' => false, 'logo' => false]]]])->assertOk();
        $this->get("/api/ventas/{$id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->post('/api/personalizacion/vista-previa/venta', ['documento' => ['papel' => 'carta']])->assertOk();
    }

    public function test_el_ticket_de_venta_lleva_el_nombre_y_los_datos_de_la_sucursal(): void
    {
        $u = $this->usuario();
        \App\Models\Sucursal::withoutGlobalScopes()->where('taller_id', $u->taller_id)
            ->update(['nombre' => 'Centro Norte', 'direccion' => 'Av. Juárez 12', 'telefono' => '6141234567']);
        $p = $this->postJson('/api/inventario', ['nombre' => 'Mica', 'categoria' => 'Micas', 'costo' => 60, 'precio' => 100, 'minimo' => 1, 'existencia_inicial' => 2])
            ->assertCreated()->json('producto.id');
        $this->abrirCaja();
        // no se vende más de lo que hay en stock
        $this->postJson('/api/ventas', ['lineas' => [['producto_id' => $p, 'cantidad' => 3, 'precio' => 100]], 'metodo' => 'EFECTIVO', 'recibido' => 300])
            ->assertStatus(422);
        $id = $this->postJson('/api/ventas', ['lineas' => [['producto_id' => $p, 'cantidad' => 2, 'precio' => 100]], 'metodo' => 'EFECTIVO', 'recibido' => 200])
            ->assertCreated()->json('venta.id');

        $this->getJson("/api/ventas/{$id}/ticket")->assertOk()
            ->assertJsonPath('venta.sucursal.nombre', 'Centro Norte')
            ->assertJsonPath('venta.sucursal.direccion', 'Av. Juárez 12')
            ->assertJsonPath('venta.sucursal.telefono', '6141234567');

        // el PDF (moderno y clásico): se guarda con qué datos se dibujó la nota y se vuelve a dibujar como HTML
        $vistas = [];
        \Illuminate\Support\Facades\View::composer(['pdf.venta', 'pdf.clasico.venta'], function ($vista) use (&$vistas) {
            $vistas[] = [$vista->getName(), $vista->getData()];
        });
        foreach (['moderno', 'clasico'] as $diseno) {
            $vistas = [];
            $this->putJson('/api/personalizacion', ['documentos' => ['venta' => ['papel' => 'ticket80', 'diseno' => $diseno]]])->assertOk();
            $this->get("/api/ventas/{$id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertNotEmpty($vistas, "No se dibujó la nota ({$diseno})");
            [$nombre, $datos] = $vistas[0];
            $html = view($nombre, $datos)->render();
            $this->assertStringContainsString('Sucursal Centro Norte', $html, $diseno);
            $this->assertStringContainsString('Av. Juárez 12', $html, $diseno);
            $this->assertStringContainsString('6141234567', $html, $diseno);
        }
    }

    public function test_letra_etiquetas_orden_y_textos_propios(): void
    {
        $this->usuario();
        $this->putJson('/api/personalizacion', ['documentos' => [
            'orden' => ['letra' => 'serif', 'tamano' => 115, 'margen' => 'angosto', 'logo_pos' => 'derecha', 'logo_tam' => 'grande',
                'etiquetas' => ['falla' => 'Problema', 'nombre' => '  ', 'inventada' => 'x'],
                'bloques' => ['qr', 'falla', 'qr', 'nada'],
                'clausulas' => "Garantía de 30 días\r\nSin devoluciones", 'texto' => 'Horario de 10 a 8'],
            'venta' => ['letra' => 'comic', 'tamano' => 999, 'margen' => 'x', 'logo_pos' => 'arriba', 'clausulas' => 'No hay cambios'],
        ]])->assertOk();

        $d = $this->getJson('/api/personalizacion')->json('documentos');
        $this->assertSame(['serif', 115, 'angosto', 'derecha', 'grande'], [$d['orden']['letra'], $d['orden']['tamano'], $d['orden']['margen'], $d['orden']['logo_pos'], $d['orden']['logo_tam']]);
        $this->assertSame('Problema', $d['orden']['etiquetas']['falla']);
        $this->assertSame('Nombre', $d['orden']['etiquetas']['nombre'], 'Vacío: el nombre de fábrica');
        $this->assertArrayNotHasKey('inventada', $d['orden']['etiquetas']);
        $this->assertSame(['qr', 'falla', 'cliente', 'revision', 'fisico', 'condiciones', 'texto'], $d['orden']['bloques'], 'Sin repetidas y con todas las partes');
        $this->assertSame("Garantía de 30 días\nSin devoluciones", $d['orden']['clausulas']);
        $this->assertSame(['auto', 100, 'normal', 'izquierda'], [$d['venta']['letra'], $d['venta']['tamano'], $d['venta']['margen'], $d['venta']['logo_pos']], 'Valores raros: los de fábrica');
        $this->assertSame(['datos', 'productos', 'totales', 'clausulas', 'texto'], $d['venta']['bloques']);

        // los PDF salen con todo eso (carta, ticket y consola)
        $id = $this->orden()->assertCreated()->json('id');
        $this->get("/api/ordenes/{$id}/pdf")->assertOk();
        $this->post('/api/personalizacion/vista-previa/orden', ['documento' => ['papel' => 'ticket58', 'letra' => 'mono', 'bloques' => ['texto', 'cliente'], 'texto' => 'Hola']])->assertOk();
        $c = $this->postJson('/api/consolas', ['cliente' => 'Luis', 'servicio' => 'Limpieza'])->assertCreated()->json('recepcion.id');
        $this->post('/api/personalizacion/vista-previa/consola', ['documento' => ['clausulas' => 'Revisión sin costo', 'bloques' => ['clausulas'], 'etiquetas' => ['servicio' => 'Qué tiene']]])->assertOk();
        $this->get("/api/consolas/{$c}/pdf")->assertOk();
    }

    public function test_solo_quien_configura_puede_cambiarla(): void
    {
        $this->usuario('Tecnico');
        $this->getJson('/api/personalizacion')->assertOk();   // los formularios la necesitan
        $this->putJson('/api/personalizacion', ['documentos' => []])->assertForbidden();
        $this->postJson('/api/personalizacion/vista-previa/orden')->assertForbidden();
    }
}
