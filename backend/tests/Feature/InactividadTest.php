<?php

namespace Tests\Feature;

use App\Models\Taller;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/** La sesión web se cierra tras 30 minutos sin usarse; la de la app de Android no. */
class InactividadTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $taller = Taller::create(['nombre' => 'Taller A', 'estado' => Taller::CORTESIA]);
        $this->usuario = User::factory()->create(['taller_id' => $taller->id, 'password' => 'secreta123']);
        $this->usuario->assignRole('Administrador');
    }

    private function entrar(string $agente): string
    {
        return $this->withHeaders(['User-Agent' => $agente])
            ->postJson('/api/login', ['email' => $this->usuario->email, 'password' => 'secreta123'])
            ->assertOk()->json('token');
    }

    private function pedirMe(string $token)
    {
        // cada petición vuelve a autenticar: sin esto el guard recuerda al usuario de la anterior
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson('/api/me');
    }

    private function envejecer(string $nombre, int $minutos): void
    {
        PersonalAccessToken::where('name', $nombre)->update(['last_used_at' => now()->subMinutes($minutos)]);
    }

    public function test_la_sesion_web_vence_tras_30_minutos_sin_uso(): void
    {
        $token = $this->entrar('Mozilla/5.0');
        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'web']);

        $this->envejecer('web', 29);
        $this->pedirMe($token)->assertOk();

        $this->envejecer('web', 31);
        $this->pedirMe($token)->assertUnauthorized();
        $this->assertDatabaseMissing('personal_access_tokens', ['name' => 'web']);
    }

    public function test_la_app_de_android_no_vence(): void
    {
        $token = $this->entrar('RepaPOSAndroid/2.4');
        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'android']);

        $this->envejecer('android', 60 * 24 * 7);
        $this->pedirMe($token)->assertOk();
    }

    public function test_el_taller_elige_los_minutos_en_configuracion(): void
    {
        $token = $this->entrar('Mozilla/5.0');
        $this->pedirMe($token)->assertJsonPath('inactividad_minutos', 30);

        $this->app['auth']->forgetGuards();
        $config = $this->withToken($token)->getJson('/api/configuracion')->assertOk()->json();
        $this->assertSame(30, $config['sesion_inactividad']);
        $this->withToken($token)->postJson('/api/configuracion', [
            'lada' => '52', 'mensaje_listo' => 'a', 'mensaje_no_quedo' => 'b', 'sesion_inactividad' => 60,
        ])->assertOk();
        $this->withToken($token)->postJson('/api/configuracion', [
            'lada' => '52', 'mensaje_listo' => 'a', 'mensaje_no_quedo' => 'b', 'sesion_inactividad' => 45,
        ])->assertUnprocessable();

        $this->pedirMe($token)->assertJsonPath('inactividad_minutos', 60);
        $this->envejecer('web', 45);
        $this->pedirMe($token)->assertOk();   // con 30 ya habría vencido
        $this->envejecer('web', 61);
        $this->pedirMe($token)->assertUnauthorized();
    }

    public function test_con_cero_minutos_no_vence_nunca(): void
    {
        config(['sanctum.inactividad' => 0]);
        $token = $this->entrar('Mozilla/5.0');

        $this->envejecer('web', 600);
        $this->pedirMe($token)->assertOk();
    }
}
