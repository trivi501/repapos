<?php

namespace Tests\Feature;

use App\Models\Ajuste;
use App\Models\Taller;
use App\Models\User;
use App\Models\WhatsappMensaje;
use App\Support\Autocontestador;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Chats de WhatsApp: lo que llega por Evolution se guarda y se contesta desde RepaPOS. */
class WhatsAppChatTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $taller = Taller::create(['nombre' => 'Taller A', 'estado' => Taller::CORTESIA]);
        $this->admin = User::factory()->create(['taller_id' => $taller->id]);
        $this->admin->assignRole('Administrador');

        config(['services.evolution.url' => 'http://evo.test', 'services.evolution.key' => 'clave-evo']);
        Http::fake([
            'evo.test/instance/connectionState/*' => Http::response(['instance' => ['state' => 'open']]),
            'evo.test/webhook/set/*' => Http::response(['webhook' => ['enabled' => true]], 201),
            'evo.test/message/sendText/*' => Http::sequence()
                ->push(['key' => ['id' => 'SALE1']], 201)
                ->push(['key' => ['id' => 'SALE2']], 201)
                ->whenEmpty(Http::response(['key' => ['id' => 'SALE3']], 201)),
        ]);
    }

    private function como(User $u): void
    {
        request()->attributes->remove('sucursal_id');
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($u);
    }

    /** Lo que manda Evolution cuando llega (o se manda desde el teléfono) un mensaje. */
    private function aviso(string $token, string $jid, string $texto, string $id, bool $deMi = false, ?string $nombre = null)
    {
        return $this->postJson("/api/whatsapp/evolution/{$token}", ['event' => 'messages.upsert', 'data' => [
            'key' => ['remoteJid' => $jid, 'fromMe' => $deMi, 'id' => $id],
            'pushName' => $nombre, 'message' => ['conversation' => $texto],
        ]])->assertOk();
    }

    public function test_los_mensajes_que_llegan_forman_chats_y_se_contesta_desde_ahi(): void
    {
        $this->como($this->admin);
        $this->postJson('/api/clientes', ['nombre' => 'Ana', 'apellido' => 'López', 'telefono' => '5512345678']);

        // al activar el WhatsApp por QR se prende el aviso de mensajes (aunque el autocontestador esté apagado)
        $this->putJson('/api/whatsapp-api', ['proveedor' => 'evolution', 'encendida' => true])->assertOk();
        Http::assertSent(fn (PeticionHttp $p) => str_contains($p->url(), '/webhook/set/') && $p['webhook']['enabled'] === true);
        $token = Ajuste::where('clave', Autocontestador::WHATSAPP_TOKEN)->value('valor');
        $this->assertNotEmpty($token);

        // el sistema manda un aviso; luego el cliente contesta (con el "1" de celular de México) y manda una foto
        $this->postJson('/api/whatsapp/enviar', ['numero' => '5512345678', 'texto' => 'Tu equipo ya está listo'])->assertOk();
        $this->aviso($token, '5215512345678@s.whatsapp.net', 'Gracias, ¿a qué hora cierran?', 'ENT1', nombre: 'Anita');
        $this->postJson("/api/whatsapp/evolution/{$token}", ['event' => 'messages.upsert', 'data' => [
            'key' => ['remoteJid' => '5215512345678@s.whatsapp.net', 'fromMe' => false, 'id' => 'ENT2'],
            'message' => ['imageMessage' => ['caption' => 'así quedó']],
        ]])->assertOk();
        // Evolution también avisa del que mandó el sistema: no se duplica
        $this->aviso($token, '5215512345678@s.whatsapp.net', 'Tu equipo ya está listo', 'SALE1', deMi: true);
        // y de uno que se mandó desde el teléfono del taller
        $this->aviso($token, '525599990000@s.whatsapp.net', 'Te espero mañana', 'TEL1', deMi: true);
        // los grupos no
        $this->aviso($token, '12345@g.us', 'hola grupo', 'GRP1');
        $this->assertSame(4, WhatsappMensaje::count());

        // lista de chats: el más reciente arriba, con el nombre del cliente y los no leídos
        $chats = $this->getJson('/api/whatsapp/chats')->assertOk()->json('chats');
        $this->assertCount(2, $chats);
        $this->assertSame('525599990000', $chats[0]['telefono']);
        $ana = $chats[1];
        $this->assertSame('525512345678', $ana['telefono']);
        $this->assertSame('Ana López', $ana['nombre']);
        $this->assertSame(2, $ana['sin_leer']);
        $this->assertSame('[Foto] así quedó', $ana['ultimo']['texto']);
        $this->assertCount(1, $this->getJson('/api/whatsapp/chats?q=ana')->json('chats'));

        // abrir el chat: en orden y quedan leídos
        $c = $this->getJson('/api/whatsapp/chats/525512345678')->assertOk();
        $this->assertSame(['saliente', 'entrante', 'entrante'], array_column($c->json('mensajes'), 'direccion'));
        $this->assertSame(0, $this->getJson('/api/whatsapp/chats')->json('chats.1.sin_leer'));

        // responder desde el chat
        $this->postJson('/api/whatsapp/chats/525512345678', ['texto' => 'Cerramos a las 8'])->assertCreated();
        Http::assertSent(fn (PeticionHttp $p) => str_contains($p->url(), '/message/sendText/') && $p['number'] === '525512345678' && $p['text'] === 'Cerramos a las 8');
        $this->assertSame('Cerramos a las 8', $this->getJson('/api/whatsapp/chats/525512345678')->json('mensajes.3.texto'));
        $this->postJson('/api/whatsapp/chats/525512345678', ['texto' => ''])->assertUnprocessable();

        // otro taller no ve estos chats
        $otro = User::factory()->create(['taller_id' => Taller::create(['nombre' => 'B', 'estado' => Taller::CORTESIA])->id]);
        $otro->assignRole('Administrador');
        $this->como($otro);
        $this->assertCount(0, $this->getJson('/api/whatsapp/chats')->json('chats'));
        $this->assertCount(0, $this->getJson('/api/whatsapp/chats/525512345678')->json('mensajes'));
        $this->postJson('/api/whatsapp/chats/525512345678', ['texto' => 'hola'])->assertUnprocessable();   // sin WhatsApp activo
    }

    public function test_apagar_el_autocontestador_no_apaga_los_chats(): void
    {
        $this->como($this->admin);
        $this->putJson('/api/whatsapp-api', ['proveedor' => 'evolution', 'encendida' => true])->assertOk();
        $this->putJson('/api/autocontestador', ['precio' => true, 'publico' => false, 'whatsapp' => false])->assertOk();
        Http::assertNotSent(fn (PeticionHttp $p) => str_contains($p->url(), '/webhook/set/') && $p['webhook']['enabled'] === false);

        $token = Ajuste::where('clave', Autocontestador::WHATSAPP_TOKEN)->value('valor');
        $this->aviso($token, '5215512345678@s.whatsapp.net', 'tienen pantalla de moto g54?', 'ENT9');
        $this->assertSame(1, WhatsappMensaje::where('direccion', 'entrante')->count());
        Http::assertNotSent(fn (PeticionHttp $p) => str_contains($p->url(), '/message/sendText/'));   // el bot no contestó

        $this->postJson('/api/whatsapp/chats/recibir')->assertOk();
    }
}
