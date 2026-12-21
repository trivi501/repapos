<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un pago en línea de la suscripción de un taller, ya confirmado por Stripe. */
class SuscripcionPago extends Model
{
    protected $table = 'suscripcion_pagos';
    protected $fillable = ['taller_id', 'plan', 'importe', 'moneda', 'automatico', 'hasta', 'stripe_ref', 'recibo_url'];

    protected function casts(): array
    {
        return ['importe' => 'float', 'automatico' => 'boolean', 'hasta' => 'date'];
    }
}
