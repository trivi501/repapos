<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * App de Android sin internet: cada operación llega con su clave única (si se reintenta no se repite)
 * y lo capturado sin conexión conserva su folio provisional y su hora real.
 */
return new class extends Migration
{
    private const TABLAS = ['ventas', 'ordenes_reparacion', 'telefonos'];

    public function up(): void
    {
        Schema::create('operaciones_app', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('clave');
            $table->string('ruta', 190);
            $table->unsignedSmallInteger('codigo')->nullable();
            $table->longText('respuesta')->nullable();   // cifrada: puede traer datos del cliente
            $table->timestamp('created_at')->nullable()->index();
            $table->unique(['user_id', 'clave']);
        });
        foreach (self::TABLAS as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->string('folio_provisional', 20)->nullable()->index();
                $table->dateTime('sin_conexion_at')->nullable();
            });
        }
        Schema::table('pagos', fn (Blueprint $table) => $table->dateTime('sin_conexion_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('pagos', fn (Blueprint $table) => $table->dropColumn('sin_conexion_at'));
        foreach (self::TABLAS as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->dropIndex(['folio_provisional']);
                $table->dropColumn(['folio_provisional', 'sin_conexion_at']);
            });
        }
        Schema::dropIfExists('operaciones_app');
    }
};
