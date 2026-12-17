<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campos que trae el inventario de Excel (exportado de otro punto de venta) y que faltaban:
 * - máximo: hasta cuántas piezas tener; al resurtir se pide lo que falta para llegar a él.
 * - departamento: la agrupación del otro sistema ("1 samsung", "4 iphone"...), aparte de la categoría.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->unsignedInteger('maximo')->default(0)->after('minimo');
            $table->string('departamento', 100)->default('')->after('categoria');
        });
    }

    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->dropColumn(['maximo', 'departamento']);
        });
    }
};
