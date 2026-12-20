<?php

namespace App\Models;

use App\Models\Concerns\DelTaller;
use App\Models\Concerns\DeSucursal;
use Illuminate\Database\Eloquent\Model;

class Salida extends Model
{
    use DelTaller, DeSucursal;

    /** Pago de productos conseguidos en otro local para venderlos. */
    public const OTROS_LOCALES = 'Pago a otros locales';

    public const CATEGORIAS = [
        'Refacciones', 'Comida', 'Pasajes / gasolina', 'Servicios (luz, internet)', 'Renta', 'Sueldos', 'Devoluciones', self::OTROS_LOCALES, 'Otro',
    ];

    protected $fillable = ['fecha', 'concepto', 'categoria', 'monto', 'notas', 'user_id'];

    protected static function booted(): void
    {
        // si se elimina el pago a otro local, lo que cubría vuelve a quedar pendiente
        static::deleting(fn (Salida $s) => VentaDetalle::where('salida_id', $s->id)
            ->update(['pagado_local' => 0, 'pagado_local_at' => null, 'salida_id' => null]));
    }

    protected function casts(): array
    {
        return ['fecha' => 'datetime', 'monto' => 'decimal:2'];
    }
}
