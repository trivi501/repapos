<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Recepción de consolas: la nota en papel (cliente, servicio, modelo y color, serie, monto, con qué se entrega,
 * observaciones, entrega y garantía) hecha PDF para imprimir y mandar por WhatsApp.
 */
return new class extends Migration
{
    private const PERMISOS = ['consolas.ver', 'consolas.crear', 'consolas.editar', 'consolas.eliminar'];

    public function up(): void
    {
        Schema::create('recepciones_consolas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('taller_id')->constrained('talleres')->cascadeOnDelete();
            $t->foreignId('sucursal_id')->constrained('sucursales')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedInteger('folio');
            $t->string('token', 40)->unique();
            $t->string('cliente');
            $t->string('telefono', 30)->nullable();
            $t->string('servicio', 500);
            $t->string('modelo_color', 150)->nullable();
            $t->string('serie', 100)->nullable();
            $t->decimal('monto', 10, 2)->default(0);
            $t->decimal('anticipo', 10, 2)->default(0);
            $t->string('recibio', 100)->nullable();
            $t->text('entrega_con')->nullable();
            $t->text('observaciones')->nullable();
            $t->date('fecha_entrega')->nullable();      // cuándo se promete
            $t->string('garantia', 60)->nullable();
            $t->dateTime('entregado_at')->nullable();   // cuándo se la llevó el cliente
            $t->string('entrego', 100)->nullable();
            $t->timestamps();
            $t->unique(['taller_id', 'folio']);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::PERMISOS as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        Role::whereIn('name', ['Superadmin', 'Administrador', 'Empleado'])->get()->each->givePermissionTo(self::PERMISOS);
        Role::where('name', 'Recepcionista')->get()->each->givePermissionTo(['consolas.ver', 'consolas.crear', 'consolas.editar']);
        Role::where('name', 'Tecnico')->get()->each->givePermissionTo(['consolas.ver', 'consolas.editar']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('recepciones_consolas');
        Permission::whereIn('name', self::PERMISOS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
