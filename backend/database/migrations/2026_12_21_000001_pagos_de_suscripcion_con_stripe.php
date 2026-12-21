<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pago en línea de la suscripción: con qué cliente de Stripe paga cada taller y el historial de lo cobrado. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('talleres', function (Blueprint $t) {
            $t->string('stripe_cliente')->nullable()->index();
            // suscripción con cobro automático (null = no tiene; paga a mano o de una sola vez)
            $t->string('stripe_suscripcion')->nullable();
            $t->string('stripe_estado', 30)->nullable();
            $t->boolean('stripe_cancela')->default(false);
        });

        Schema::create('suscripcion_pagos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('taller_id')->constrained('talleres')->cascadeOnDelete();
            $t->string('plan', 10);
            $t->decimal('importe', 10, 2);
            $t->string('moneda', 3);
            $t->boolean('automatico')->default(false);
            $t->date('hasta');
            // factura o sesión de Stripe: única, para no abonar dos veces el mismo pago
            $t->string('stripe_ref')->unique();
            $t->text('recibo_url')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suscripcion_pagos');
        Schema::table('talleres', function (Blueprint $t) {
            $t->dropIndex(['stripe_cliente']);
            $t->dropColumn(['stripe_cliente', 'stripe_suscripcion', 'stripe_estado', 'stripe_cancela']);
        });
    }
};
