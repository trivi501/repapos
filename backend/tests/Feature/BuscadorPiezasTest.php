<?php

namespace Tests\Feature;

use App\Models\Producto;
use App\Models\Taller;
use App\Models\User;
use App\Support\BuscadorPiezas;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Búsqueda aproximada de piezas, autocontestador y módulos que usa cada taller. */
class BuscadorPiezasTest extends TestCase
{
    use RefreshDatabase;

    private const CATALOGO = [
        ['id' => 1, 'codigo' => 'P-G54', 'nombre' => 'Pantalla Moto G54 con marco', 'categoria' => 'Pantallas', 'marca' => 'Motorola', 'modelos' => 'XT2343-1, G54 Power'],
        ['id' => 2, 'codigo' => '', 'nombre' => 'Batería Moto G54', 'categoria' => 'Baterías', 'marca' => '', 'modelos' => ''],
        ['id' => 3, 'codigo' => '', 'nombre' => 'Pantalla Motorola G84', 'categoria' => 'Pantallas', 'marca' => '', 'modelos' => ''],
        ['id' => 4, 'codigo' => '', 'nombre' => 'Pantalla Samsung A32 OLED', 'categoria' => 'Pantallas', 'marca' => '', 'modelos' => 'SM-A325M'],
        ['id' => 5, 'codigo' => '', 'nombre' => 'Pantalla iPhone 13 Pro Max', 'categoria' => 'Pantallas', 'marca' => '', 'modelos' => ''],
        ['id' => 6, 'codigo' => '', 'nombre' => 'Pantalla iPhone 13', 'categoria' => 'Pantallas', 'marca' => '', 'modelos' => ''],
        ['id' => 7, 'codigo' => '', 'nombre' => 'Centro de carga Redmi Note 12', 'categoria' => 'Centros de carga', 'marca' => 'Xiaomi', 'modelos' => ''],
        ['id' => 8, 'codigo' => '', 'nombre' => 'CONTROL GAME SIR TARANTULA 8K', 'categoria' => 'Accesorios', 'marca' => '', 'modelos' => ''],
    ];

    private function ids(string $consulta): array
    {
        return array_map(fn ($r) => $r['producto']['id'], (new BuscadorPiezas(self::CATALOGO))->buscar($consulta)['resultados']);
    }

    public function test_motorola_y_moto_son_la_misma_marca_sin_importar_espacios_ni_mayusculas(): void
    {
        foreach (['MOTOROLA G54 pantalla', 'pantalla moto g54', 'Pantalla MotoG54', 'pantalla moto g 54', '¿Tienen pantalla de moto g54?'] as $q) {
            $this->assertSame([1], $this->ids($q), $q);
        }
        // sin decir la pieza: todo lo que hay para ese modelo
        $this->assertEqualsCanonicalizing([1, 2], $this->ids('motorola g54'));
    }

    public function test_apodos_de_otras_marcas(): void
    {
        $this->assertSame([4], $this->ids('galaxy a32'));
        $this->assertSame([4], $this->ids('sam a32 display'));
        $this->assertSame([4], $this->ids('sm-a325m'));            // modelo técnico
        $this->assertSame([6, 5], $this->ids('ip 13'));            // el exacto primero, luego el parecido
        $this->assertSame([5, 6], $this->ids('pantalla iphone 13 pro max'));
        $this->assertSame([7], $this->ids('puerto de carga xiaomi note 12'));
    }

    public function test_tolera_faltas_de_ortografia_pero_no_en_los_numeros(): void
    {
        $this->assertSame([1], $this->ids('pantaya motorrola g54'));
        $this->assertSame([2], $this->ids('bateira moto g54'));
        $this->assertSame([7], $this->ids('pin de carga redmy note12'));
        // G45 y G84 son otros teléfonos: no se ofrecen como si fueran el G54
        $this->assertSame([], $this->ids('pantalla moto g45'));
        $this->assertSame([3], $this->ids('pantalla moto g84'));
        $this->assertSame([], $this->ids('pantalla moto g5'));
    }

    public function test_pieza_y_marca_distintas_no_se_mezclan(): void
    {
        $this->assertSame([2], $this->ids('bateria g54'));           // no ofrece la pantalla
        $this->assertSame([], $this->ids('pantalla samsung g54'));   // G54 de otra marca
    }

    public function test_accesorios_por_palabras_aunque_no_sean_marca_y_modelo(): void
    {
        foreach (['tiernes control game sir', 'GAME SIR', 'gamesir', 'controles gamesir', 'tienes el tarantula'] as $q) {
            $this->assertSame([8], $this->ids($q), $q);
        }
        // otro control: solo como parecido, no como "sí tenemos"
        $r = (new BuscadorPiezas(self::CATALOGO))->buscar('control xbox')['resultados'];
        $this->assertSame('parecido', $r[0]['nivel']);
        $this->assertLessThan(0.85, $r[0]['puntos']);
    }

    public function test_sin_modelo_es_una_pregunta_vaga(): void
    {
        $b = new BuscadorPiezas(self::CATALOGO);
        foreach (['tienen pantallas?', 'pantalla motorola', 'hola buenas tardes'] as $q) {
            $this->assertTrue($b->buscar($q)['vago'], $q);
        }
        $this->assertFalse($b->buscar('moto g54')['vago']);
        $this->assertSame(1, $b->buscar('P-G54')['resultados'][0]['producto']['id']);   // código exacto primero
    }

    private function admin(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $t = Taller::create(['nombre' => 'Taller Uno', 'estado' => Taller::CORTESIA]);
        $u = User::factory()->create(['taller_id' => $t->id]);
        $u->assignRole('Administrador');
        Sanctum::actingAs($u);

        return $u;
    }

    private function pieza(string $nombre, int $hay, array $extra = []): Producto
    {
        request()->attributes->remove('sucursal_id');
        $r = $this->postJson('/api/inventario', $extra + [
            'nombre' => $nombre, 'categoria' => 'Pantallas', 'costo' => 300, 'precio' => 650, 'minimo' => 1, 'existencia_inicial' => $hay,
        ])->assertCreated();

        return Producto::withoutGlobalScopes()->findOrFail($r->json('producto.id'));
    }

    public function test_autocontestador_dice_si_hay_y_pide_el_modelo_si_no_lo_mandan(): void
    {
        $this->admin();
        $this->pieza('Pantalla Moto G54', 3, ['marca' => 'Motorola', 'modelos' => 'XT2343-1']);
        $this->pieza('Pantalla Samsung A32', 0);

        $r = $this->getJson('/api/inventario-buscar?q='.urlencode('tienen pantalla de MOTOROLA G54?'))->assertOk();
        $this->assertStringContainsString('Sí tenemos', $r->json('texto'));
        $this->assertStringContainsString('3 disponibles', $r->json('texto'));
        $this->assertStringContainsString('$650', $r->json('texto'));
        $this->assertStringContainsString('Compatible con: XT2343-1', $r->json('texto'));
        $r->assertJsonPath('resultados.0.nombre', 'Pantalla Moto G54')->assertJsonPath('resultados.0.hay', 3)->assertJsonPath('resultados.0.nivel', 'exacto');

        $r = $this->getJson('/api/inventario-buscar?q='.urlencode('pantalla galaxy a32'))->assertOk();
        $this->assertStringContainsString('no tenemos en existencia', $r->json('texto'));

        $r = $this->getJson('/api/inventario-buscar?q='.urlencode('tienen pantallas?'))->assertOk();
        $this->assertTrue($r->json('vago'));
        $this->assertStringContainsString('MOTOROLA G54', $r->json('texto'));

        // la lista del inventario también busca aproximado
        $this->getJson('/api/inventario?q='.urlencode('moto g 54'))->assertOk()->assertJsonCount(1, 'productos');
        $this->getJson('/api/inventario?q=pantalla')->assertOk()->assertJsonCount(2, 'productos');

        // sin precio, si el taller no quiere decirlo; y página pública con enlace
        $token = $this->putJson('/api/autocontestador', ['precio' => false, 'publico' => true])->assertOk()->json('token');
        $this->assertSame(24, strlen($token));
        Sanctum::actingAs(new User);   // la página pública no usa sesión
        $this->app['auth']->forgetGuards();
        $texto = $this->getJson("/api/publico/piezas/{$token}/preguntar?q=".urlencode('moto g54'))->assertOk()->json('texto');
        $this->assertStringContainsString('Sí tenemos', $texto);
        $this->assertStringNotContainsString('$', $texto);
        $this->getJson('/api/publico/piezas/'.str_repeat('x', 24).'/preguntar?q=g54')->assertNotFound();
    }

    public function test_contesta_solo_en_whatsapp_por_qr_cuando_preguntan_por_una_pieza(): void
    {
        config(['services.evolution.url' => 'http://evo.test', 'services.evolution.key' => 'clave-evo']);
        Http::fake([
            'evo.test/instance/connectionState/*' => Http::response(['instance' => ['state' => 'open']]),
            'evo.test/webhook/set/*' => Http::response(['webhook' => ['enabled' => true]], 201),
            'evo.test/message/sendText/*' => Http::response(['key' => ['id' => 'BAE5']], 201),
        ]);
        $u = $this->admin();
        $this->pieza('Pantalla Moto G54', 2, ['marca' => 'Motorola']);

        // sin WhatsApp vinculado por QR no se puede prender
        $this->putJson('/api/autocontestador', ['precio' => true, 'publico' => false, 'whatsapp' => true])->assertUnprocessable();

        $this->putJson('/api/whatsapp-api', ['proveedor' => 'evolution', 'dueno' => '5599998888', 'encendida' => true])->assertOk();
        $this->putJson('/api/autocontestador', ['precio' => true, 'publico' => false, 'whatsapp' => true])
            ->assertOk()->assertJsonPath('whatsapp', true)->assertJsonPath('whatsapp_disponible', true);
        $instancia = 'repapos-taller-'.$u->taller_id;
        $url = null;
        Http::assertSent(function (PeticionHttp $p) use ($instancia, &$url) {
            if (! str_ends_with($p->url(), "/webhook/set/{$instancia}")) {
                return false;
            }
            $url = $p['webhook']['url'];

            return $p['webhook']['enabled'] === true && $p['webhook']['events'] === ['MESSAGES_UPSERT'];
        });
        $ruta = parse_url($url, PHP_URL_PATH);

        $llega = fn (string $texto, array $key = []) => $this->postJson($ruta, [
            'event' => 'messages.upsert', 'instance' => $instancia,
            'data' => ['key' => $key + ['remoteJid' => '5215512345678@s.whatsapp.net', 'fromMe' => false, 'id' => uniqid()], 'message' => ['conversation' => $texto]],
        ])->assertOk()->json('contestados');

        // plática que no es de piezas: no contesta
        $this->assertSame(0, $llega('hola, ¿ya quedó mi celular?'));
        // pregunta sin modelo: le pide el modelo; y el siguiente mensaje completa la pregunta
        $this->assertSame(1, $llega('¿tienen pantallas?'));
        Http::assertSent(fn (PeticionHttp $p) => str_contains($p->url(), '/message/sendText/') && $p['number'] === '5215512345678'
            && str_contains($p['text'], 'MOTOROLA G54'));
        $this->assertSame(1, $llega('moto g54'));
        Http::assertSent(fn (PeticionHttp $p) => str_contains($p->url(), '/message/sendText/') && str_contains($p['text'], 'Sí tenemos')
            && str_contains($p['text'], '2 disponibles'));
        // lo que manda el propio taller y los grupos no se contestan
        $this->assertSame(0, $llega('pantalla moto g54', ['fromMe' => true]));
        $this->assertSame(0, $llega('pantalla moto g54', ['remoteJid' => '1203630@g.us']));
        // contacto con id (@lid): contesta al número real
        $this->assertSame(1, $llega('bateria moto g54', ['remoteJid' => '12345@lid', 'remoteJidAlt' => '5215511112222@s.whatsapp.net']));
        Http::assertSent(fn (PeticionHttp $p) => str_contains($p->url(), '/message/sendText/') && $p['number'] === '5215511112222');

        // empieza con "hola": lo saluda y le pide la pieza (solo una vez), y luego le contesta sin signos de interrogación
        $otro = ['remoteJid' => '5215533334444@s.whatsapp.net'];
        $this->assertSame(1, $llega('Holaaa buenas tardes', $otro));
        Http::assertSent(fn (PeticionHttp $p) => str_contains($p->url(), '/message/sendText/') && $p['number'] === '5215533334444'
            && str_contains($p['text'], 'Gracias por escribir') && str_contains($p['text'], 'pantalla MOTOROLA G54'));
        $this->assertSame(0, $llega('hola', $otro));
        $this->assertSame(1, $llega('moto g54', $otro));
        // directo, sin saludo ni signos
        $this->assertSame(1, $llega('tienen pantalla moto g54', ['remoteJid' => '5215555556666@s.whatsapp.net']));
        $this->assertSame(1, $llega('moto g54', ['remoteJid' => '5215577778888@s.whatsapp.net']));
        // accesorios: directo (con faltas) y después del saludo
        $this->pieza('CONTROL GAME SIR TARANTULA 8K', 1, ['categoria' => 'Accesorios', 'precio' => 1700]);
        $this->assertSame(1, $llega('tiernes control game sir', ['remoteJid' => '5215512121212@s.whatsapp.net']));
        Http::assertSent(fn (PeticionHttp $p) => str_contains($p->url(), '/message/sendText/') && $p['number'] === '5215512121212' && str_contains($p['text'], 'Sí tenemos') && str_contains($p['text'], 'TARANTULA'));
        $gamer = ['remoteJid' => '5215513131313@s.whatsapp.net'];
        $this->assertSame(1, $llega('HOLA', $gamer));
        $this->assertSame(1, $llega('GAME SIR', $gamer));
        Http::assertSent(fn (PeticionHttp $p) => str_contains($p->url(), '/message/sendText/') && $p['number'] === '5215513131313' && str_contains($p['text'], 'Sí tenemos'));
        // en la misma plática puede mandar otro modelo u otra pieza y se vuelve a cotizar
        $this->pieza('Batería Moto G54', 4, ['categoria' => 'Baterías', 'marca' => 'Motorola', 'precio' => 300]);
        $this->pieza('Pantalla Samsung A32', 1, ['marca' => 'Samsung']);
        $cliente = ['remoteJid' => '5215514141414@s.whatsapp.net'];
        $ultimo = function () {
            $p = collect(Http::recorded())->map(fn ($x) => $x[0])->filter(fn ($p) => str_contains($p->url(), '/message/sendText/'))->last();

            return $p['text'];
        };
        $this->assertSame(1, $llega('pantalla moto g54', $cliente));
        $this->assertStringContainsString('Pantalla Moto G54', $ultimo());
        $this->assertSame(1, $llega('y la de samsung a32', $cliente));      // otro modelo: pantalla de A32
        $this->assertStringContainsString('Pantalla Samsung A32', $ultimo());
        $this->assertSame(1, $llega('moto g84', $cliente));                 // modelo que no hay: lo dice
        $this->assertStringContainsString('No encontré', $ultimo());
        $this->assertStringContainsString('pantalla', $ultimo());
        $this->assertSame(1, $llega('moto g54', $cliente));
        $this->assertSame(1, $llega('y bateria?', $cliente));               // otra pieza para el mismo modelo
        $this->assertStringContainsString('Batería Moto G54', $ultimo());
        $this->assertSame(1, $llega('game sir', $cliente));                 // cambia de tema: se busca solo
        $this->assertStringContainsString('TARANTULA', $ultimo());
        // un modelo en medio de otra plática no se contesta
        $this->assertSame(0, $llega('mi moto g54 no prende', ['remoteJid' => '5215599990000@s.whatsapp.net']));

        // con el código equivocado no entra; apagado no contesta
        $this->postJson('/api/whatsapp/evolution/'.str_repeat('x', 32), ['event' => 'messages.upsert'])->assertNotFound();
        $this->putJson('/api/autocontestador', ['precio' => true, 'publico' => false, 'whatsapp' => false])->assertOk()->assertJsonPath('whatsapp', false);
        $this->assertSame(0, $llega('pantalla moto g54'));
    }

    public function test_calidad_de_la_pieza_y_pantallas_mas_vendidas_del_mes(): void
    {
        $this->admin();
        $oled = $this->pieza('Pantalla Moto G54', 10, ['marca' => 'Motorola', 'calidad' => 'OLED', 'precio' => 900]);
        $incell = $this->pieza('Pantalla Moto G54', 10, ['marca' => 'Motorola', 'calidad' => 'Incell', 'precio' => 550]);
        $a32 = $this->pieza('Pantalla Samsung A32', 10, ['calidad' => 'Original']);
        $bateria = $this->pieza('Batería Moto G54', 10, ['categoria' => 'Baterías']);

        // el cliente ve las dos calidades con su precio
        $texto = $this->getJson('/api/inventario-buscar?q='.urlencode('pantalla moto g54'))->assertOk()->json('texto');
        $this->assertStringContainsString('Pantalla Moto G54 (OLED)', $texto);
        $this->assertStringContainsString('Pantalla Moto G54 (Incell)', $texto);
        $this->getJson("/api/inventario/{$oled->id}")->assertJsonPath('calidad', 'OLED');

        // vendidas en mostrador + usadas en reparaciones; las devueltas no cuentan
        $vender = fn (Producto $p, int $n) => $this->postJson("/api/inventario/{$p->id}/movimiento", ['tipo' => 'venta', 'piezas' => $n])->assertOk();
        $vender($incell, 3);
        $vender($oled, 1);
        $vender($bateria, 5);
        \App\Support\Inventario::usarEnReparacion($oled, 1, \App\Models\Sucursal::actualId(), 'Orden 1');
        \App\Support\Inventario::usarEnReparacion($a32, 1, \App\Models\Sucursal::actualId(), 'Orden 2');
        \App\Support\Inventario::regresarDeReparacion($a32, 1, \App\Models\Sucursal::actualId(), 'Se quitó de la orden');

        $r = $this->getJson('/api/inventario-mas-vendidos')->assertOk();
        $r->assertJsonPath('categoria', 'Pantallas')->assertJsonPath('dias', 30)->assertJsonCount(2, 'productos');
        $r->assertJsonPath('productos.0.id', $incell->id)->assertJsonPath('productos.0.total', 3);
        $r->assertJsonPath('productos.1.calidad', 'OLED')->assertJsonPath('productos.1.mostrador', 1)->assertJsonPath('productos.1.reparaciones', 1);
        $this->getJson('/api/inventario-mas-vendidos?categoria=Baterías&dias=7')->assertJsonPath('productos.0.total', 5);
    }

    public function test_lista_para_resurtir_en_excel_y_whatsapp(): void
    {
        $this->admin();
        $this->pieza('Pantalla Moto G54', 1, ['calidad' => 'OLED', 'minimo' => 3, 'costo' => 300]);   // pedir 5
        $this->pieza('Batería Moto G54', 2, ['categoria' => 'Baterías', 'minimo' => 2, 'costo' => 100]); // justo en el mínimo: pedir 2
        $this->pieza('Pantalla Samsung A32', 9, ['minimo' => 2]);                                     // alcanza
        $this->pieza('Funda', 0, ['categoria' => 'Fundas', 'minimo' => 0]);                           // sin mínimo: no avisa

        $r = $this->getJson('/api/inventario-resurtir')->assertOk()->assertJsonCount(2, 'productos');
        $r->assertJsonPath('costo_estimado', 1700);
        $this->assertStringContainsString('Pantalla Moto G54 (OLED)', $r->json('texto'));
        $this->assertStringContainsString('Pedir: *5*', $r->json('texto'));
        $this->assertStringContainsString('2 productos, 7 piezas', $r->json('texto'));

        $r = $this->get('/api/inventario-resurtir/exportar')->assertOk()->assertDownload('resurtir_'.now()->format('Y-m-d').'.xlsx');
        $xlsx = $this->leerExcel($r);
        $this->assertStringContainsString('Para resurtir', $xlsx);
        $this->assertStringContainsString('<t xml:space="preserve">Pantalla Moto G54</t>', $xlsx);
        $this->assertStringContainsString('<v>1700.0</v>', $xlsx);   // costo estimado total, como número
        $this->assertStringNotContainsString('Samsung', $xlsx);
    }

    public function test_un_modulo_apagado_desaparece_del_menu_y_de_la_api(): void
    {
        $u = $this->admin();
        $this->getJson('/api/modulos')->assertOk()->assertJsonFragment(['clave' => 'inventario', 'activo' => true]);
        $this->putJson('/api/modulos', ['activos' => ['reparaciones', 'ventas', 'caja']])->assertOk();

        $me = $this->getJson('/api/me')->assertOk();
        $this->assertNotContains('inventario.ver', $me->json('permissions'));
        $this->assertNotContains('telefonos.ver', $me->json('permissions'));
        $this->assertContains('ventas.ver', $me->json('permissions'));
        $this->assertSame(['reparaciones', 'ventas', 'caja'], $me->json('modulos'));
        $this->getJson('/api/inventario')->assertForbidden();
        $this->getJson('/api/ventas')->assertOk();

        $this->putJson('/api/modulos', ['activos' => array_keys(\App\Support\Modulos::LISTA)])->assertOk();
        $this->getJson('/api/inventario')->assertOk();
    }
}
