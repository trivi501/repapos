<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Firma de enterado del cliente (dibujada con el dedo en su celular o en el mostrador) en reparaciones y consolas. */
return new class extends Migration
{
    private const TABLAS = ['ordenes_reparacion', 'recepciones_consolas'];

    public function up(): void
    {
        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, function (Blueprint $t) {
                $t->string('firma_ruta')->nullable();
                $t->string('firma_nombre', 150)->nullable();
                $t->dateTime('firmado_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn(['firma_ruta', 'firma_nombre', 'firmado_at']));
        }
    }
};
