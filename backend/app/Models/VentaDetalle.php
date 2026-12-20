<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Renglón de una venta. No lleva taller_id: se llega a él siempre por su venta (que sí está separada por taller).
 * Con local_origen, la pieza se consiguió en otro local: no sale del inventario y su costo se le debe a ese local.
 */
class VentaDetalle extends Model
{
    public $timestamps = false;
    protected $fillable = ['producto_id', 'nombre', 'cantidad', 'devuelto', 'precio', 'costo', 'importe',
        'local_origen', 'pagado_local', 'pagado_local_at', 'salida_id'];

    /** Internos: ni el ticket del cliente ni quien no ve costos los deben recibir (makeVisible en el controlador). */
    public const INTERNOS = ['costo', 'local_origen', 'pagado_local', 'pagado_local_at', 'salida_id'];
    protected $hidden = self::INTERNOS;

    protected function casts(): array
    {
        return ['cantidad' => 'integer', 'devuelto' => 'integer', 'precio' => 'decimal:2', 'costo' => 'decimal:2', 'importe' => 'decimal:2',
            'pagado_local' => 'decimal:2', 'pagado_local_at' => 'datetime'];
    }

    /** Piezas que todavía se pueden devolver. */
    public function getDevolviblesAttribute(): int
    {
        return $this->cantidad - $this->devuelto;
    }

    /** Piezas que sí se quedaron vendidas (ninguna si se canceló la venta). */
    public function getVendidasAttribute(): int
    {
        return $this->venta->estatus === Venta::CANCELADA ? 0 : $this->cantidad - $this->devuelto;
    }

    /** Lo que se le debe al local de origen; negativo si ya se le pagó y la pieza se devolvió. */
    public function getDebeLocalAttribute(): float
    {
        return $this->local_origen === null ? 0.0
            : round($this->vendidas * (float) $this->costo - (float) $this->pagado_local, 2);
    }

    /** Lo que se cobró por el renglón, ya con su parte del descuento de la venta. */
    public function getCobradoAttribute(): float
    {
        $subtotal = (float) $this->venta->subtotal;

        return $subtotal > 0 ? round($this->vendidas * (float) $this->precio * (float) $this->venta->total / $subtotal, 2) : 0.0;
    }

    /** Solo lo conseguido en otros locales, de las ventas del taller y la sucursal actuales. */
    public function scopeDeOtroLocal(Builder $q): Builder
    {
        return $q->whereNotNull('local_origen')->whereHas('venta');
    }

    public function scopeSinLiquidar(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w
            ->where(fn ($a) => $a->whereHas('venta', fn ($v) => $v->where('estatus', '!=', Venta::CANCELADA))
                ->whereRaw('ABS((cantidad - devuelto) * costo - pagado_local) > 0.004'))
            ->orWhere(fn ($b) => $b->whereHas('venta', fn ($v) => $v->where('estatus', Venta::CANCELADA))->where('pagado_local', '>', 0)));
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }
}
