<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Gráfica "Reparaciones por usuario y clientes" con su propio permiso: muestra cuántas dio de alta cada
 * compañero. Los administradores la ven por su rol; a los demás se les marca en Usuarios si el dueño quiere.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'panel.usuarios', 'guard_name' => 'web']);
        Role::whereIn('name', ['Superadmin', 'Administrador'])->get()->each->givePermissionTo('panel.usuarios');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'panel.usuarios')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
