<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Campos que cada taller agrega a sus formularios (ej. "Cuenta Google", "Contraseña Wi-Fi"): sus valores van aquí. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['ordenes_reparacion', 'recepciones_consolas'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->json('extras')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['ordenes_reparacion', 'recepciones_consolas'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn('extras'));
        }
    }
};
