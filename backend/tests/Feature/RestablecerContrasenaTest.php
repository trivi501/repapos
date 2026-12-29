<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\Taller;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Restablecer la contraseña de otra persona con una al azar, para mandársela por WhatsApp. */
class RestablecerContrasenaTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(Taller $t, string ...$roles): User
    {
        $u = User::factory()->create(['taller_id' => $t->id]);
        $u->assignRole($roles);

        return $u;
    }

    private function como(User $u): static
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($u);

        return $this;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_el_administrador_restablece_la_de_su_gente(): void
    {
        $t = Taller::create(['nombre' => 'A', 'estado' => Taller::CORTESIA]);
        $admin = $this->usuario($t, 'Administrador');
        $tecnico = $this->usuario($t, 'Tecnico');
        $tecnico->createToken('web');

        $r = $this->como($admin)->postJson("/api/usuarios/{$tecnico->id}/restablecer")->assertOk();
        $clave = $r->json('password');
        $this->assertMatchesRegularExpression('/^[a-z2-9]{4}-[a-z2-9]{4}-[a-z2-9]{4}$/', $clave);
        $this->assertStringContainsString($clave, $r->json('texto'));
        $this->assertStringContainsString($tecnico->email, $r->json('texto'));
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->assertTrue(Hash::check($clave, $tecnico->fresh()->password));
        $this->assertSame(0, $tecnico->tokens()->count());   // se cierran sus sesiones
        $this->postJson('/api/login', ['email' => $tecnico->email, 'password' => $clave])->assertOk();
        // queda quién lo hizo, nunca la contraseña
        $this->assertTrue(Bitacora::where('descripcion', 'like', 'Restableció la contraseña%')->exists());
        $this->assertFalse(Bitacora::where('descripcion', 'like', "%{$clave}%")->orWhere('datos', 'like', "%{$clave}%")->exists());

        $this->assertNotSame($clave, $this->como($admin)->postJson("/api/usuarios/{$tecnico->id}/restablecer")->json('password'));
        $this->postJson("/api/usuarios/{$admin->id}/restablecer")->assertUnprocessable();   // la suya, en su perfil
    }

    public function test_quien_no_puede(): void
    {
        $t = Taller::create(['nombre' => 'A', 'estado' => Taller::CORTESIA]);
        $admin = $this->usuario($t, 'Administrador');
        $dueno = $this->usuario($t, 'Superadmin');
        $gerente = $this->usuario($t, 'Gerente');
        $otro = $this->usuario(Taller::create(['nombre' => 'B', 'estado' => Taller::CORTESIA]), 'Administrador');

        $this->como($gerente)->postJson("/api/usuarios/{$admin->id}/restablecer")->assertForbidden();
        $this->como($admin)->postJson("/api/usuarios/{$otro->id}/restablecer")->assertNotFound();
        $this->postJson("/api/usuarios/{$dueno->id}/restablecer")->assertForbidden();
        $this->postJson("/api/admin/talleres/{$otro->taller_id}/usuarios/{$otro->id}/restablecer")->assertForbidden();
    }

    public function test_el_dueno_del_sistema_restablece_la_del_administrador_de_un_taller(): void
    {
        $mio = Taller::create(['nombre' => 'Mío', 'estado' => Taller::CORTESIA]);
        $dueno = $this->usuario($mio, 'Superadmin', 'Administrador');
        $t = Taller::create(['nombre' => 'B', 'estado' => Taller::PRUEBA, 'prueba_hasta' => today()->subDay(), 'whatsapp' => '525512345678']);
        $admin = $this->usuario($t, 'Administrador');
        $tecnico = $this->usuario($t, 'Tecnico');

        $this->como($dueno);
        $this->assertSame($admin->id, collect($this->getJson('/api/admin/talleres')->json('talleres'))->firstWhere('id', $t->id)['admin']['id']);
        $r = $this->postJson("/api/admin/talleres/{$t->id}/usuarios/{$admin->id}/restablecer")->assertOk()->assertJsonPath('numero', '525512345678');
        $this->assertTrue(Hash::check($r->json('password'), $admin->fresh()->password));
        $this->assertSame(1, Bitacora::withoutGlobalScopes()->where('taller_id', $t->id)->count());

        $this->postJson("/api/admin/talleres/{$mio->id}/usuarios/{$admin->id}/restablecer")->assertNotFound();
        $this->postJson("/api/admin/talleres/{$t->id}/usuarios/{$tecnico->id}/restablecer")->assertNotFound();
        $this->postJson("/api/admin/talleres/{$mio->id}/usuarios/{$dueno->id}/restablecer")->assertUnprocessable();
    }

    public function test_el_dueno_da_de_alta_un_taller(): void
    {
        $dueno = $this->usuario(Taller::create(['nombre' => 'Mío', 'estado' => Taller::CORTESIA]), 'Superadmin', 'Administrador');
        $datos = ['taller' => 'Nuevo', 'whatsapp' => "\u{202A}+52 55.1234.5678\u{202C}", 'name' => 'Ana', 'email' => 'ana@ejemplo.test'];
        $r = $this->como($dueno)->postJson('/api/admin/talleres', $datos)->assertCreated()->assertJsonPath('numero', '525512345678');
        $this->postJson('/api/login', ['email' => 'ana@ejemplo.test', 'password' => $r->json('password')])->assertOk();
        $this->assertSame(Taller::PRUEBA, Taller::where('nombre', 'Nuevo')->value('estado'));

        $this->postJson('/api/admin/talleres', $datos)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->como(User::where('email', 'ana@ejemplo.test')->first())->postJson('/api/admin/talleres', $datos)->assertForbidden();
    }

    public function test_el_registro_acepta_el_whatsapp_pegado_desde_el_celular(): void
    {
        $datos = ['taller' => 'T', 'name' => 'Ana', 'password' => 'clave-larga', 'password_confirmation' => 'clave-larga'];
        $this->postJson('/api/registro', $datos + ['email' => 'a@ejemplo.test', 'whatsapp' => "\u{202A}+52 55 1234 5678\u{202C}"])->assertCreated();
        $this->assertSame('525512345678', Taller::where('nombre', 'T')->value('whatsapp'));
        $this->postJson('/api/registro', $datos + ['email' => 'b@ejemplo.test', 'whatsapp' => '12345'])->assertJsonValidationErrors('whatsapp');
        $this->postJson('/api/registro', $datos + ['email' => 'b@ejemplo.test', 'whatsapp' => 'sin número'])->assertJsonValidationErrors('whatsapp');
    }
}
