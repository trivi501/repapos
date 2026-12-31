<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quién recomendó a cada cliente: otro cliente del taller (referido_por_id)
 * o alguien que no está dado de alta, solo con su nombre (referido_por_nombre).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->foreignId('referido_por_id')->nullable()->after('notas')->constrained('clientes')->nullOnDelete();
            $table->string('referido_por_nombre', 120)->nullable()->after('referido_por_id');
        });
    }

    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referido_por_id');
            $table->dropColumn('referido_por_nombre');
        });
    }
};
