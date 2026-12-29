<?php

namespace Tests\Feature;

use App\Models\Ajuste;
use App\Models\Sucursal;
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

/** Cada sucursal puede mandar y recibir con su propio WhatsApp; las demás usan el general del taller. */
class WhatsAppSucursalTest extends TestCase
{
    use RefreshDatabase;

    private Taller $taller;
    private User $admin;
    private Sucursal $centro;
    private Sucursal $norte;
    private int $envios = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->taller = Taller::create(['nombre' => 'Taller A', 'estado' => Taller::CORTESIA]);
        $this->admin = User::factory()->create(['taller_id' => $this->taller->id]);
        $this->admin->assignRole('Administrador');
        // el taller ya nace con una sucursal: esa es Centro
        $this->centro = Sucursal::withoutGlobalScopes()->where('taller_id', $this->taller->id)->firstOrFail();
        $this->centro->update(['nombre' => 'Centro']);
        $this->norte = $this->sucursal('Norte', $this->taller);

        config(['services.evolution.url' => 'http://evo.test', 'services.evolution.key' => 'clave-evo']);
        Http::fake([
            'evo.test/instance/connectionState/*' => Http::response(['instance' => ['state' => 'open']]),
            'evo.test/webhook/set/*' => Http::response(['webhook' => ['enabled' => true]], 201),
            'evo.test/message/sendText/*' => fn () => Http::response(['key' => ['id' => 'SALE'.++$this->envios]], 201),
            'evo.test/instance/logout/*' => Http::response(['status' => 'SUCCESS']),
        ]);
    }

    private function sucursal(string $nombre, Taller $t): Sucursal
    {
        $s = new Sucursal(['nombre' => $nombre, 'direccion' => '', 'telefono' => '']);
        $s->taller_id = $t->id;
        $s->save();

        return $s;
    }

    /** Trabaja como ese usuario en esa sucursal. */
    private function en(?Sucursal $s, ?User $u = null): static
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('ajustes.cache');
        Sanctum::actingAs(($u ?? $this->admin)->fresh());
        $this->withHeaders(['X-Sucursal' => (string) $s?->id]);

        return $this;
    }

    private function activar(?Sucursal $s, array $d = [])
    {
        return $this->putJson('/api/whatsapp-api'.($s ? "?sucursal={$s->id}" : ''), $d + ['propio' => true, 'proveedor' => 'evolution', 'encendida' => true]);
    }

    private function salioDe(string $instancia, string $texto): void
    {
        Http::assertSent(fn (PeticionHttp $p) => str_ends_with($p->url(), "/message/sendText/{$instancia}") && $p['text'] === $texto);
    }

    public function test_cada_sucursal_manda_con_su_numero_y_las_demas_con_el_general(): void
    {
        $general = "repapos-taller-{$this->taller->id}";
        $propia = "{$general}-sucursal-{$this->norte->id}";
        $this->en($this->centro)->activar(null, ['dueno' => '5511112222'])->assertOk();

        // sin número propio, Norte usa el general
        $this->en($this->norte)->postJson('/api/whatsapp/enviar', ['numero' => '5512345678', 'texto' => 'uno'])->assertOk();
        $this->salioDe($general, 'uno');

        $this->en($this->centro)->activar($this->norte)->assertOk();
        $cfg = $this->en($this->centro)->getJson("/api/whatsapp-api?sucursal={$this->norte->id}")->assertOk();
        $this->assertSame([$propia, true, true], [$cfg->json('evolution.instancia'), $cfg->json('propio'), $cfg->json('activa')]);
        $this->assertSame([false, true], array_column($cfg->json('sucursales'), 'propio'));

        $this->en($this->norte)->postJson('/api/whatsapp/enviar', ['numero' => '5512345678', 'texto' => 'dos'])->assertOk();
        $this->salioDe($propia, 'dos');
        $this->en($this->centro)->postJson('/api/whatsapp/enviar', ['numero' => '5512345678', 'texto' => 'tres'])->assertOk();
        $this->salioDe($general, 'tres');
        // sin destinatario: el dueño del taller, porque Norte no tiene uno propio
        $this->en($this->norte)->postJson('/api/whatsapp/enviar', ['texto' => 'corte'])->assertOk();
        Http::assertSent(fn (PeticionHttp $p) => str_ends_with($p->url(), $propia) && ($p['number'] ?? '') === '525511112222');

        // reenviar sale del mismo número aunque se esté en otra sucursal
        $dos = WhatsappMensaje::withoutGlobalScopes()->where('texto', 'dos')->first();
        $this->en($this->centro)->postJson("/api/whatsapp/mensajes/{$dos->id}/reenviar")->assertOk();
        $this->assertSame(2, WhatsappMensaje::where('texto', 'dos')->where('sucursal_id', $this->norte->id)->count());

        // vuelve al general
        $this->en($this->centro)->putJson("/api/whatsapp-api?sucursal={$this->norte->id}", ['propio' => false])->assertOk();
        $this->en($this->norte)->postJson('/api/whatsapp/enviar', ['numero' => '5512345678', 'texto' => 'cuatro'])->assertOk();
        $this->salioDe($general, 'cuatro');
    }

    public function test_con_numero_propio_apagado_no_se_manda_del_general(): void
    {
        $this->en($this->centro)->activar(null)->assertOk();
        $this->en($this->centro)->activar($this->norte, ['encendida' => false])->assertOk();
        $this->en($this->norte)->postJson('/api/whatsapp/enviar', ['numero' => '5512345678', 'texto' => 'hola'])->assertUnprocessable();
        // la pantalla sabe en qué sucursal envía directo y en cuál abre WhatsApp
        $this->assertSame([true, false], array_column($this->getJson('/api/me')->json('sucursales'), 'whatsapp_api'));
    }

    public function test_los_chats_y_el_autocontestador_van_por_numero(): void
    {
        $general = "repapos-taller-{$this->taller->id}";
        $propia = "{$general}-sucursal-{$this->norte->id}";
        $this->en($this->centro)->activar(null)->assertOk();
        $this->en($this->centro)->activar($this->norte)->assertOk();
        $this->en($this->centro)->putJson('/api/autocontestador', ['precio' => true, 'publico' => false, 'whatsapp' => true])->assertOk();
        $token = Ajuste::withoutGlobalScopes()->where('clave', Autocontestador::WHATSAPP_TOKEN)->value('valor');

        $aviso = fn (string $instancia, string $id) => $this->postJson("/api/whatsapp/evolution/{$token}", ['event' => 'messages.upsert', 'instance' => $instancia, 'data' => [
            'key' => ['remoteJid' => '5215512345678@s.whatsapp.net', 'fromMe' => false, 'id' => $id], 'message' => ['conversation' => 'hola'],
        ]]);
        $this->app['auth']->forgetGuards();
        $aviso($propia, 'E1')->assertOk()->assertJson(['contestados' => 1]);
        Http::assertSent(fn (PeticionHttp $p) => str_ends_with($p->url(), "/sendText/{$propia}"));
        Http::assertNotSent(fn (PeticionHttp $p) => str_ends_with($p->url(), "/sendText/{$general}"));
        $aviso('repapos-taller-999', 'E2')->assertNotFound();

        $this->assertCount(1, $this->en($this->norte)->getJson('/api/whatsapp/chats')->assertJsonPath('sucursal', 'Norte')->json('chats'));
        $this->assertCount(2, $this->getJson('/api/whatsapp/chats/525512345678')->json('mensajes'));
        $this->assertCount(0, $this->en($this->centro)->getJson('/api/whatsapp/chats')->assertJsonPath('sucursal', null)->json('chats'));
    }

    public function test_solo_se_configura_lo_que_toca(): void
    {
        $ajena = $this->sucursal('Ajena', Taller::create(['nombre' => 'B', 'estado' => Taller::CORTESIA]));
        $this->en($this->centro)->getJson("/api/whatsapp-api?sucursal={$ajena->id}")->assertNotFound();
        $this->activar($ajena)->assertNotFound();

        // quien está fijo en una sucursal no toca el número de otra
        $fijo = User::factory()->create(['taller_id' => $this->taller->id, 'sucursal_id' => $this->norte->id]);
        $fijo->assignRole('Gerente');
        $this->en(null, $fijo)->activar($this->centro)->assertForbidden();
        $this->activar($this->norte)->assertOk();
        $this->assertCount(1, $this->getJson('/api/whatsapp-api')->json('sucursales'));
    }

    public function test_al_borrar_la_sucursal_se_desvincula_su_numero(): void
    {
        $this->en($this->centro)->activar($this->norte)->assertOk();
        $this->deleteJson("/api/sucursales/{$this->norte->id}")->assertNoContent();
        Http::assertSent(fn (PeticionHttp $p) => $p->method() === 'DELETE' && str_contains($p->url(), "-sucursal-{$this->norte->id}"));
        $this->assertSame(0, Ajuste::where('clave', 'like', "%@{$this->norte->id}")->count());
    }
}
