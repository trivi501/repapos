<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marca y modelos compatibles de cada pieza, para la búsqueda aproximada y el autocontestador
 * ("¿tienen pantalla de moto g54?"). "modelos" lleva los modelos separados por coma,
 * con sus nombres comerciales o técnicos (G54, XT2343-1...).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->string('marca', 60)->default('')->after('categoria');
            $table->string('modelos', 500)->default('')->after('marca');
        });
    }

    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->dropColumn(['marca', 'modelos']);
        });
    }
};
