<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\Producto;
use App\Models\Taller;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Bitácora (quién hizo qué) y rol Gerente (opera todo menos usuarios, roles, respaldos, datos del taller y costos). */
class BitacoraTest extends TestCase
{
    use RefreshDatabase;

    private Taller $taller;

    private User $admin;

    private Producto $mica;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->taller = Taller::create(['nombre' => 'Taller A', 'estado' => Taller::CORTESIA]);
        $this->admin = $this->usuario($this->taller, 'Administrador');
        $this->como($this->admin);
        $id = $this->postJson('/api/inventario', ['nombre' => 'Mica 9D', 'costo' => 20, 'precio' => 100, 'minimo' => 1, 'existencia_inicial' => 10])
            ->assertCreated()->json('producto.id');
        $this->mica = Producto::findOrFail($id);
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

    /** @return array<int, string> */
    private function textos(?string $tipo = null): array
    {
        return collect($this->getJson('/api/bitacora'.($tipo ? "?tipo={$tipo}" : ''))->assertOk()->json('registros.data'))
            ->pluck('descripcion')->all();
    }

    public function test_el_gerente_opera_todo_menos_usuarios_respaldos_y_costos(): void
    {
        $gerente = $this->usuario($this->taller, 'Gerente');
        foreach (['ventas.cancelar', 'inventario.movimiento', 'cortes.guardar', 'sucursales.crear', 'salidas.eliminar', 'bitacora.ver', 'panel.ingresos'] as $p) {
            $this->assertTrue($gerente->can($p), "El gerente debe poder {$p}");
        }
        foreach (['usuarios.ver', 'usuarios.crear', 'roles.editar', 'respaldo.descargar', 'taller.editar', 'ordenes.ver_costos'] as $p) {
            $this->assertFalse($gerente->can($p), "El gerente no debe poder {$p}");
        }

        $this->como($gerente);
        $this->getJson('/api/usuarios')->assertForbidden();
        $this->getJson('/api/respaldo')->assertForbidden();
        $this->getJson('/api/bitacora')->assertOk();
        // el inventario no le enseña costos ni lo invertido
        $inv = $this->getJson('/api/inventario')->assertOk();
        $this->assertArrayNotHasKey('valor', $inv->json());
        $this->assertArrayNotHasKey('costo', $inv->json('productos.0'));

        // y el administrador lo puede dar de alta como Gerente
        $this->como($this->admin);
        $this->postJson('/api/usuarios', ['name' => 'Rosa', 'email' => 'rosa@taller.mx', 'password' => 'password123', 'roles' => ['Gerente']])->assertCreated();
        $this->assertContains('Creó el usuario Rosa (rosa@taller.mx) con rol Gerente.', $this->textos('usuarios'));
    }

    public function test_solo_administrador_y_gerente_ven_la_bitacora(): void
    {
        foreach (['Empleado', 'Recepcionista', 'Tecnico'] as $rol) {
            $this->como($this->usuario($this->taller, $rol));
            $this->getJson('/api/bitacora')->assertForbidden();
        }
    }

    public function test_registra_entradas_ventas_canceladas_devoluciones_y_caja(): void
    {
        $this->postJson('/api/login', ['email' => $this->admin->email, 'password' => 'mala'])->assertUnprocessable();
        $this->postJson('/api/login', ['email' => $this->admin->email, 'password' => 'password'])->assertOk();

        $this->como($this->admin);
        $this->postJson('/api/cortes/abrir', ['fondo' => 500])->assertSuccessful();
        $venta = $this->postJson('/api/ventas', ['lineas' => [['producto_id' => $this->mica->id, 'cantidad' => 3, 'precio' => 100]], 'metodo' => 'EFECTIVO'])
            ->assertCreated()->json('venta');
        $venta['folio'] = \App\Models\Venta::findOrFail($venta['id'])->folio;
        $detalle = $this->getJson("/api/ventas/{$venta['id']}")->json('detalles.0.id');
        $this->postJson("/api/ventas/{$venta['id']}/devolver", ['piezas' => [$detalle => 1], 'nota' => 'Venía rayada'])->assertOk();
        $this->postJson("/api/ventas/{$venta['id']}/cancelar")->assertOk();
        $this->postJson('/api/salidas', ['fecha' => now()->toDateTimeString(), 'concepto' => 'Garrafón', 'monto' => 40, 'categoria' => 'Otros'])->assertCreated();
        $this->postJson('/api/cortes/cerrar', ['contado' => 450])->assertOk();

        $todo = implode("\n", $this->textos());
        $this->assertStringContainsString("Intento de entrada de {$this->admin->name} con contraseña incorrecta.", $todo);
        $this->assertStringContainsString("{$this->admin->name} entró al sistema (web).", $todo);
        $this->assertStringContainsString('Abrió la caja con $500.00 de fondo.', $todo);
        $this->assertStringContainsString("Devolución en la venta {$venta['folio']} por \$100.00 (se regresó \$100.00 en efectivo): Venía rayada", $todo);
        $this->assertStringContainsString("Canceló la venta {$venta['folio']} de \$300.00.", $todo);
        $this->assertStringContainsString('Registró una salida de dinero: Garrafón $40.00.', $todo);
        $this->assertStringContainsString('Cerró la caja con el corte del turno 1', $todo);

        // queda quién y dónde; el filtro por tipo funciona
        $fila = $this->getJson('/api/bitacora?tipo=venta_cancelada')->assertOk()->json('registros.data.0');
        $this->assertSame($this->admin->name, $fila['usuario']);
        $this->assertNotNull($fila['sucursal']);
        $this->assertCount(1, $this->textos('venta_cancelada'));
    }

    public function test_registra_ajustes_precios_borrados_y_el_costo_solo_lo_ve_el_dueno(): void
    {
        $this->postJson("/api/inventario/{$this->mica->id}/movimiento", ['tipo' => 'ajuste', 'piezas' => 7, 'nota' => 'Conteo de cierre'])->assertOk();
        $this->putJson("/api/inventario/{$this->mica->id}", ['nombre' => 'Mica 9D', 'costo' => 25, 'precio' => 120, 'minimo' => 1])->assertOk();
        $otro = $this->postJson('/api/inventario', ['nombre' => 'Funda vieja', 'costo' => 5, 'precio' => 30, 'minimo' => 0])->json('producto.id');
        $this->deleteJson("/api/inventario/{$otro}")->assertNoContent();

        $todo = $this->textos();
        $this->assertContains('Ajustó Mica 9D de 10 a 7 pieza(s): Conteo de cierre', $todo);
        $this->assertContains('Cambió el precio $100.00 → $120.00 de Mica 9D.', $todo);
        $this->assertContains('Cambió el costo de Mica 9D. $20.00 → $25.00', $todo);
        $this->assertContains('Borró el producto Funda vieja del catálogo, con sus existencias en todas las sucursales.', $todo);
        // la existencia inicial al dar de alta no es un ajuste
        $this->assertCount(1, $this->textos('ajuste'));

        $this->como($this->usuario($this->taller, 'Gerente'));
        $this->assertContains('Cambió el costo de Mica 9D.', $this->textos('precio'));
    }

    public function test_cada_taller_ve_solo_su_bitacora(): void
    {
        $this->postJson("/api/inventario/{$this->mica->id}/movimiento", ['tipo' => 'ajuste', 'piezas' => 1])->assertOk();
        $otro = Taller::create(['nombre' => 'Taller B', 'estado' => Taller::CORTESIA]);
        $this->como($this->usuario($otro, 'Administrador'));
        $this->assertSame([], $this->textos());
        $this->assertSame(1, Bitacora::withoutGlobalScopes()->where('taller_id', $this->taller->id)->where('tipo', 'ajuste')->count());
    }
}
