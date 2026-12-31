<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Programa de referidos entre talleres: el taller que recomienda RepaPOS a otro gana un porcentaje
 * de todo lo que el recomendado paga de su suscripción.
 * (Quita además el "¿quién lo recomendó?" de los clientes del taller, que no era lo que se buscaba.)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('clientes', 'referido_por_id')) {
            Schema::table('clientes', function (Blueprint $t) {
                $t->dropConstrainedForeignId('referido_por_id');
                $t->dropColumn('referido_por_nombre');
            });
        }

        Schema::table('talleres', function (Blueprint $t) {
            // va en el enlace de registro: repapos.tech/registro?ref=CODIGO
            $t->string('codigo_referido', 12)->nullable()->unique()->after('notas');
            $t->foreignId('referido_por_id')->nullable()->after('codigo_referido')->constrained('talleres')->nullOnDelete();
            // porcentaje especial de este taller cuando recomienda (null = el general)
            $t->decimal('comision_porcentaje', 5, 2)->nullable()->after('referido_por_id');
        });

        // la comisión se calcula al registrar cada pago y se queda fija, aunque después cambie el porcentaje
        Schema::table('suscripcion_pagos', function (Blueprint $t) {
            $t->foreignId('comision_taller_id')->nullable()->after('recibo_url')->constrained('talleres')->nullOnDelete();
            $t->decimal('comision_porcentaje', 5, 2)->nullable()->after('comision_taller_id');
            $t->decimal('comision_importe', 10, 2)->nullable()->after('comision_porcentaje');
            $t->timestamp('comision_pagada_at')->nullable()->after('comision_importe');
        });

        // opciones del dueño del sistema (no de un taller)
        Schema::create('ajustes_sistema', function (Blueprint $t) {
            $t->string('clave')->primary();
            $t->text('valor');
        });

        foreach (DB::table('talleres')->whereNull('codigo_referido')->pluck('id') as $id) {
            DB::table('talleres')->where('id', $id)->update(['codigo_referido' => self::codigo()]);
        }
    }

    private static function codigo(): string
    {
        // mismas letras que Taller::codigoNuevo(): sin 0/O ni 1/I/L, que se confunden
        $letras = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do {
            $c = '';
            for ($i = 0; $i < 6; $i++) {
                $c .= $letras[random_int(0, strlen($letras) - 1)];
            }
        } while (DB::table('talleres')->where('codigo_referido', $c)->exists());

        return $c;
    }

    public function down(): void
    {
        Schema::dropIfExists('ajustes_sistema');
        Schema::table('suscripcion_pagos', function (Blueprint $t) {
            $t->dropConstrainedForeignId('comision_taller_id');
            $t->dropColumn(['comision_porcentaje', 'comision_importe', 'comision_pagada_at']);
        });
        Schema::table('talleres', function (Blueprint $t) {
            $t->dropConstrainedForeignId('referido_por_id');
            $t->dropUnique(['codigo_referido']);
            $t->dropColumn(['codigo_referido', 'comision_porcentaje']);
        });
    }
};
