<?php

namespace App\Models;

use App\Models\Concerns\DelTaller;
use App\Models\Concerns\DeSucursal;
use App\Support\SinConexion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pago extends Model
{
    use DelTaller, DeSucursal;

    protected static function booted(): void
    {
        // cobrado en la app sin internet: entra al turno que le toca, con su hora real a la vista
        static::creating(function (Pago $p) {
            if ((float) $p->monto > 0 && $hora = SinConexion::capturado()) {
                $p->fecha = SinConexion::fechaDeCobro();
                $p->sin_conexion_at = $hora;
                $marca = ' · hecho sin conexión '.$hora->format('d/m/Y H:i');
                $p->descripcion = mb_substr((string) $p->descripcion, 0, 255 - mb_strlen($marca)).$marca;
            }
        });
    }

    protected $fillable = ['fecha', 'telefono_id', 'orden_id', 'venta_id', 'locatario_id', 'descripcion', 'concepto', 'monto', 'metodo', 'user_id'];

    protected function casts(): array
    {
        return ['fecha' => 'datetime', 'monto' => 'decimal:2', 'sin_conexion_at' => 'datetime'];
    }

    public function telefono(): BelongsTo
    {
        return $this->belongsTo(Telefono::class);
    }
}
