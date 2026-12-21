<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Los pagos en pesos pasan a Mercado Pago; el historial es el mismo sin importar con quién se pagó. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suscripcion_pagos', fn (Blueprint $t) => $t->renameColumn('stripe_ref', 'referencia'));
        Schema::table('talleres', function (Blueprint $t) {
            $t->string('mp_suscripcion')->nullable()->index();
            // cobro automático que se abrió y todavía no se autoriza
            $t->string('mp_pendiente')->nullable()->index();
            $t->boolean('mp_fallido')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('talleres', function (Blueprint $t) {
            $t->dropIndex(['mp_suscripcion']);
            $t->dropIndex(['mp_pendiente']);
            $t->dropColumn(['mp_suscripcion', 'mp_pendiente', 'mp_fallido']);
        });
        Schema::table('suscripcion_pagos', fn (Blueprint $t) => $t->renameColumn('referencia', 'stripe_ref'));
    }
};
