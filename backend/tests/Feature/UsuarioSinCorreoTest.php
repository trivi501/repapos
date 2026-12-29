<?php

namespace Tests\Feature;

use App\Models\Taller;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Quien no tiene correo entra con un nombre de usuario. */
class UsuarioSinCorreoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create(['taller_id' => Taller::create(['nombre' => 'A', 'estado' => Taller::CORTESIA])->id]);
        $this->admin->assignRole('Administrador');
        Sanctum::actingAs($this->admin);
    }

    private function crear(array $d)
    {
        return $this->postJson('/api/usuarios', $d + ['name' => 'Juan', 'password' => 'clave-larga', 'roles' => ['Tecnico']]);
    }

    private function entrar(string $con, string $clave = 'clave-larga')
    {
        return $this->postJson('/api/login', ['email' => $con, 'password' => $clave]);
    }

    public function test_se_crea_y_entra_solo_con_usuario(): void
    {
        $this->crear(['usuario' => ' Juan.Centro ', 'email' => null])->assertCreated()->assertJsonPath('usuario', 'juan.centro')->assertJsonPath('email', null);
        $this->entrar('JUAN.centro ')->assertOk()->assertJsonPath('user.usuario', 'juan.centro');
        $this->entrar('juan.centro', 'otra-clave')->assertUnprocessable();
        $this->entrar('nadie')->assertUnprocessable();
        // varios sin correo no chocan entre sí
        $this->crear(['usuario' => 'ana.centro'])->assertCreated();
        $this->assertCount(1, $this->getJson('/api/usuarios?buscar=ana.c')->json('data'));
    }

    public function test_con_correo_sigue_igual_y_hace_falta_uno_de_los_dos(): void
    {
        $this->crear(['email' => 'juan@correo.test'])->assertCreated();
        $this->entrar('juan@correo.test')->assertOk();
        $this->crear([])->assertJsonValidationErrors('email');
        $this->crear(['usuario' => 'con espacio'])->assertJsonValidationErrors('usuario');
        $this->crear(['usuario' => 'a@b.c'])->assertJsonValidationErrors('usuario');   // el @ es solo de los correos
        $this->crear(['usuario' => 'juan'])->assertCreated();
        $this->crear(['usuario' => 'JUAN'])->assertJsonValidationErrors('usuario');
    }

    public function test_editar_agrega_usuario_y_la_app_anterior_no_lo_borra(): void
    {
        $id = $this->crear(['email' => 'juan@correo.test'])->json('id');
        $base = ['name' => 'Juan', 'roles' => ['Tecnico']];
        $this->putJson("/api/usuarios/{$id}", $base + ['usuario' => 'juan', 'email' => 'juan@correo.test'])->assertOk();
        // la app de Android ya instalada no manda "usuario"
        $this->putJson("/api/usuarios/{$id}", $base + ['email' => 'juan@correo.test'])->assertOk();
        $this->assertSame('juan', User::find($id)->usuario);
        $this->putJson("/api/usuarios/{$id}", $base + ['usuario' => 'juan', 'email' => ''])->assertOk();
        $this->assertNull(User::find($id)->email);
        $this->putJson("/api/usuarios/{$id}", $base + ['usuario' => '', 'email' => ''])->assertUnprocessable();
    }

    public function test_perfil_y_contrasena_al_azar_sin_correo(): void
    {
        $u = User::find($this->crear(['usuario' => 'juan'])->json('id'));
        $r = $this->postJson("/api/usuarios/{$u->id}/restablecer")->assertOk()->assertJsonPath('acceso', 'juan');
        $this->assertStringContainsString('Usuario: juan', $r->json('texto'));
        $this->entrar('juan', $r->json('password'))->assertOk();

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($u->fresh());
        $this->putJson('/api/perfil', ['name' => 'Juan P', 'usuario' => 'juan.p', 'email' => null])->assertOk()->assertJsonPath('user.usuario', 'juan.p');
    }

    public function test_el_dueno_da_de_alta_un_taller_sin_correo(): void
    {
        $this->admin->assignRole('Superadmin');
        $r = $this->postJson('/api/admin/talleres', ['taller' => 'Dulcell', 'name' => 'Ana', 'usuario' => 'dulcell'])->assertCreated();
        $this->entrar('dulcell', $r->json('password'))->assertOk();
        $this->postJson('/api/admin/talleres', [])->assertJsonValidationErrors(['taller', 'name', 'email']);
        // el registro público sí pide correo
        $this->postJson('/api/registro', ['taller' => 'X', 'name' => 'X', 'usuario' => 'equis', 'password' => 'clave-larga', 'password_confirmation' => 'clave-larga'])->assertJsonValidationErrors('email');
    }
}
