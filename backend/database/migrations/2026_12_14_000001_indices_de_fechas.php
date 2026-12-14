<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índices por sucursal y fecha: el Panel y los filtros por periodo recorrían la tabla completa.
 * Con cientos de teléfonos y órdenes por mes, así se responde sin leer todo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telefonos', function (Blueprint $t) {
            $t->index(['sucursal_id', 'fecha_recibido']);
            $t->index(['sucursal_id', 'fecha_entrega']);
        });
        Schema::table('ordenes_reparacion', function (Blueprint $t) {
            $t->index(['sucursal_id', 'fecha_recepcion']);
            $t->index(['sucursal_id', 'fecha_entrega_real']);
        });
    }

    public function down(): void
    {
        Schema::table('telefonos', function (Blueprint $t) {
            $t->dropIndex(['sucursal_id', 'fecha_recibido']);
            $t->dropIndex(['sucursal_id', 'fecha_entrega']);
        });
        Schema::table('ordenes_reparacion', function (Blueprint $t) {
            $t->dropIndex(['sucursal_id', 'fecha_recepcion']);
            $t->dropIndex(['sucursal_id', 'fecha_entrega_real']);
        });
    }
};
