<?php

namespace Tests\Feature;

use App\Models\ErrorSistema;
use App\Models\Taller;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Pantalla "Errores": junta los de la página web y los del servidor, sin datos personales. */
class ErroresTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function usuario(string ...$roles): User
    {
        $u = User::factory()->create(['taller_id' => Taller::create(['nombre' => 'T'.Str::random(4), 'estado' => Taller::CORTESIA])->id]);
        $u->assignRole($roles);

        return $u;
    }

    private function avisar(array $d = [])
    {
        return $this->postJson('/api/errores', $d + ['tipo' => 'TypeError', 'mensaje' => 'x is undefined', 'pantalla' => '/reparaciones/15?q=juan', 'detalle' => 'at chunk-AB12.js:1:20']);
    }

    public function test_los_de_la_web_se_juntan_y_se_resuelven(): void
    {
        $this->avisar()->assertNoContent();   // también sin sesión
        foreach ([$this->usuario('Tecnico'), $this->usuario('Tecnico')] as $i => $u) {
            Sanctum::actingAs($u);
            $this->avisar(['pantalla' => "/reparaciones/{$i}"])->assertNoContent();
        }
        $this->assertSame(1, ErrorSistema::count());

        $this->getJson('/api/admin/errores')->assertForbidden();
        Sanctum::actingAs($this->usuario('Administrador'));
        $this->getJson('/api/admin/errores')->assertForbidden();   // los talleres no los ven

        Sanctum::actingAs($this->usuario('Superadmin'));
        $e = $this->getJson('/api/admin/errores')->assertOk()->json('errores.data.0');
        $this->assertSame([3, 2, '/reparaciones/{id}'], [$e['veces'], $e['talleres'], $e['pantalla']]);

        $this->patchJson("/api/admin/errores/{$e['id']}", ['resuelto' => true])->assertOk();
        $this->assertCount(0, $this->getJson('/api/admin/errores')->json('errores.data'));
        $this->assertCount(1, $this->getJson('/api/admin/errores?estado=resueltos')->json('errores.data'));
        $this->avisar();   // volvió a salir
        $this->assertCount(1, $this->getJson('/api/admin/errores?origen=web&q=undefined')->json('errores.data'));
    }

    public function test_no_guarda_datos_personales(): void
    {
        $this->avisar(['mensaje' => 'fallo ana@correo.com 55 1234 5678 password=secreto1', 'detalle' => 'Bearer 12|abcdefghijklmnopqrstuvwxyz', 'pantalla' => '/orden/abcdefghijklmnopqrstuvwxyz']);
        $e = ErrorSistema::first();
        $todo = $e->mensaje.$e->detalle.$e->pantalla;
        foreach (['ana@', '1234', 'secreto1', 'abcdef'] as $dato) {
            $this->assertStringNotContainsString($dato, $todo);
        }
    }

    public function test_los_del_servidor_se_guardan_aunque_se_deshaga_la_operacion(): void
    {
        Route::middleware(['api', 'auth:sanctum', 'operacion'])->post('api/_falla', fn () => throw new \RuntimeException('algo tronó'));
        Route::middleware('api')->get('api/_sql', fn () => DB::table('no_existe')->where('nombre', 'Dato Privado')->get());
        $u = $this->usuario('Administrador');
        Sanctum::actingAs($u);
        $this->withHeaders(['X-Operacion' => (string) Str::uuid()])->postJson('/api/_falla')->assertStatus(500);
        $e = ErrorSistema::where('mensaje', 'algo tronó')->firstOrFail();
        $this->assertSame(['servidor', 'POST api/_falla', $u->id], [$e->origen, $e->pantalla, $e->user_id]);

        $this->getJson('/api/_sql')->assertStatus(500);
        $e = ErrorSistema::where('tipo', 'QueryException')->firstOrFail();
        $this->assertStringNotContainsString('Dato Privado', $e->mensaje.$e->detalle);

        // lo que solo es un dato mal capturado o sin permiso no es un error del sistema
        $this->postJson('/api/login', [])->assertUnprocessable();
        $this->assertSame(2, ErrorSistema::count());
    }

    public function test_los_viejos_se_borran_solos(): void
    {
        $this->avisar();
        $this->travel(ErrorSistema::DIAS + 1)->days();
        $this->avisar(['mensaje' => 'reciente']);
        $this->artisan('model:prune')->assertSuccessful();
        $this->assertSame(['reciente'], ErrorSistema::pluck('mensaje')->all());
    }
}
