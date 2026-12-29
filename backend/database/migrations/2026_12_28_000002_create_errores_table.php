<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Errores de la página web y del servidor, para la pantalla "Errores" del dueño del sistema. Los repetidos van en una sola fila. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('errores', function (Blueprint $table) {
            $table->id();
            $table->char('huella', 64)->unique();
            $table->string('origen', 10);            // web | servidor
            $table->string('tipo', 120);
            $table->string('mensaje', 500);
            $table->string('pantalla', 200)->default('');
            $table->text('detalle')->nullable();
            $table->string('navegador', 60)->default('');
            $table->unsignedInteger('veces')->default(0);
            $table->json('talleres')->nullable();    // ids de los talleres a los que les ha salido
            // a quién le salió la última vez
            $table->foreignId('taller_id')->nullable()->constrained('talleres')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('primera_vez')->nullable();
            $table->timestamp('ultima_vez')->nullable()->index();
            $table->timestamp('resuelto_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('errores');
    }
};
