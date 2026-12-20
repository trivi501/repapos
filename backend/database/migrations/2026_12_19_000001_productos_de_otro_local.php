<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - Productos conseguidos en otro local: de dónde salió cada renglón de la venta y cuánto se le ha pagado a ese local.
 * - Alta exprés: productos dados de alta al venderlos, que faltan por completar (costo, mínimo, categoría…).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('venta_detalles', function (Blueprint $t) {
            $t->string('local_origen', 120)->nullable()->index();   // null = producto propio
            $t->decimal('pagado_local', 10, 2)->default(0);         // lo que ya se le pagó a ese local
            $t->dateTime('pagado_local_at')->nullable();
            // si se pagó con dinero de la caja
            $t->foreignId('salida_id')->nullable()->constrained('salidas')->nullOnDelete();
        });
        Schema::table('productos', function (Blueprint $t) {
            $t->boolean('por_completar')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('venta_detalles', function (Blueprint $t) {
            $t->dropConstrainedForeignId('salida_id');
            $t->dropIndex(['local_origen']);
            $t->dropColumn(['local_origen', 'pagado_local', 'pagado_local_at']);
        });
        Schema::table('productos', fn (Blueprint $t) => $t->dropColumn('por_completar'));
    }
};
