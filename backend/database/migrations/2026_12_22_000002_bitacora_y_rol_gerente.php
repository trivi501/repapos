<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Bitácora: quién hizo qué, cuándo y en qué sucursal (solo lo delicado: entradas al sistema, cancelaciones,
 * devoluciones, caja, salidas de dinero, ajustes y traspasos, cambios de precio o costo, borrados, usuarios y roles).
 * Rol Gerente: opera todo menos usuarios, roles, respaldos, datos del taller, suscripción y costos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bitacora', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('talleres')->cascadeOnDelete();
            $table->unsignedBigInteger('sucursal_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('tipo', 40);
            $table->string('descripcion', 500);
            $table->json('datos')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['taller_id', 'created_at']);
            $table->index(['taller_id', 'tipo']);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'bitacora.ver', 'guard_name' => 'web']);
        Role::whereIn('name', ['Superadmin', 'Administrador'])->get()->each->givePermissionTo('bitacora.ver');
        Role::firstOrCreate(['name' => 'Gerente', 'guard_name' => 'web'])
            ->syncPermissions(RolesAndPermissionsSeeder::permisosGerente(Permission::pluck('name')));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('bitacora');
        Role::where('name', 'Gerente')->delete();
        Permission::where('name', 'bitacora.ver')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
