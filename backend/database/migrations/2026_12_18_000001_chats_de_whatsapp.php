<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Los mensajes de WhatsApp pasan a ser chats: además de lo que manda el sistema se guardan los que llegan
 * (y los que se mandan desde el teléfono), con el nombre del contacto y si ya se leyeron.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_mensajes', function (Blueprint $table) {
            $table->string('direccion', 10)->default('saliente')->after('telefono');   // saliente o entrante
            $table->string('nombre', 100)->nullable()->after('direccion');            // como se llama en WhatsApp
            $table->timestamp('leido_at')->nullable()->after('meta_id');
            $table->index(['taller_id', 'telefono', 'id']);
            $table->index('meta_id');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_mensajes', function (Blueprint $table) {
            $table->dropIndex(['taller_id', 'telefono', 'id']);
            $table->dropIndex(['meta_id']);
            $table->dropColumn(['direccion', 'nombre', 'leido_at']);
        });
    }
};
