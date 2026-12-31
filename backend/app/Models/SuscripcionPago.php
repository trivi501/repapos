<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un pago en línea de la suscripción de un taller, ya confirmado por Mercado Pago o Stripe. */
class SuscripcionPago extends Model
{
    protected $table = 'suscripcion_pagos';
    protected $fillable = ['taller_id', 'plan', 'importe', 'moneda', 'automatico', 'hasta', 'referencia', 'recibo_url'];

    protected function casts(): array
    {
        return ['importe' => 'float', 'automatico' => 'boolean', 'hasta' => 'date',
            'comision_porcentaje' => 'float', 'comision_importe' => 'float', 'comision_pagada_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // si al taller lo recomendó otro, a ese le toca su porcentaje de este pago (queda fijo aunque luego cambie)
        static::creating(function (SuscripcionPago $p) {
            $quien = Taller::find($p->taller_id)?->referidoPor;
            if ($quien && $p->importe > 0) {
                $p->comision_taller_id = $quien->id;
                $p->comision_porcentaje = $quien->porcentajeComision();
                $p->comision_importe = round($p->importe * $p->comision_porcentaje / 100, 2);
            }
        });
    }

    public function taller(): BelongsTo
    {
        return $this->belongsTo(Taller::class);
    }

    /** Pago anotado a mano por el dueño del sistema (efectivo, transferencia). */
    public static function manual(Taller $t, int $meses, float $importe, string $moneda = 'MXN'): self
    {
        return static::create([
            'taller_id' => $t->id, 'plan' => $meses.' mes'.($meses === 1 ? '' : 'es'), 'importe' => $importe, 'moneda' => strtoupper($moneda),
            'automatico' => false, 'hasta' => $t->pagado_hasta, 'referencia' => 'manual-'.\Illuminate\Support\Str::uuid(),
        ]);
    }

    /**
     * Registra un pago y extiende el plan del taller. $t debe venir bloqueado (lockForUpdate) dentro de una transacción.
     * Devuelve false si ese pago ya se había abonado.
     */
    public static function abonar(Taller $t, string $referencia, string $plan, float $importe, string $moneda, bool $automatico, ?Carbon $minimo = null, ?string $recibo = null): bool
    {
        if (static::where('referencia', $referencia)->exists()) {
            return false;
        }
        // se suma a lo que le queda pagado o de prueba, para que no pierda días por pagar antes
        $vence = $t->pagado_hasta?->gte(today()) ? $t->pagado_hasta : ($t->estado === Taller::PRUEBA ? $t->prueba_hasta : null);
        $base = $vence?->gte(today()) ? $vence->copy() : today();
        $hasta = $plan === 'anual' ? $base->addYearNoOverflow() : $base->addMonthNoOverflow();
        if ($minimo?->gt($hasta)) {
            $hasta = $minimo;
        }
        static::create([
            'taller_id' => $t->id, 'plan' => $plan, 'importe' => $importe, 'moneda' => strtoupper($moneda),
            'automatico' => $automatico, 'hasta' => $hasta, 'referencia' => $referencia, 'recibo_url' => $recibo,
        ]);
        $t->pagado_hasta = $hasta;
        // suspender y dar cortesía son decisiones del dueño del sistema: un pago no las cambia
        if (! in_array($t->estado, [Taller::SUSPENDIDO, Taller::CORTESIA], true)) {
            $t->estado = Taller::ACTIVO;
        }
        $t->save();

        return true;
    }
}
