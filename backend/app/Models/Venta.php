<?php

namespace App\Models;

use App\Models\Concerns\DelTaller;
use App\Models\Concerns\DeSucursal;
use App\Support\SinConexion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** Venta de mostrador de productos del inventario (al contado o, a locatarios, a crédito). */
class Venta extends Model
{
    use DelTaller, DeSucursal;

    public const EFECTIVO = 'EFECTIVO';
    public const TARJETA = 'TARJETA';
    public const TRANSFERENCIA = 'TRANSFERENCIA';
    public const METODOS = [self::EFECTIVO, self::TARJETA, self::TRANSFERENCIA];   // con los que entra dinero
    public const CREDITO = 'CRÉDITO';                                                // se paga después (solo locatarios)
    public const MIXTO = 'MIXTO';                                                    // con dos o más formas en el mismo cobro

    public const PAGADA = 'PAGADA';
    public const PENDIENTE = 'CRÉDITO';     // a crédito, todavía debe
    public const CANCELADA = 'CANCELADA';

    public const CLIENTE = 'CLIENTE';       // cliente final (mostrador), precio público
    public const LOCATARIO = 'LOCATARIO';   // locatario, precio de locatario

    protected $fillable = ['tipo', 'locatario_id', 'cliente_nombre', 'cliente_telefono', 'subtotal', 'descuento', 'total', 'pagado', 'devuelto',
        'metodo', 'recibido', 'estatus', 'cancelada_at', 'pago_id', 'user_id'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2', 'descuento' => 'decimal:2', 'total' => 'decimal:2', 'pagado' => 'decimal:2',
            'devuelto' => 'decimal:2', 'recibido' => 'decimal:2', 'cancelada_at' => 'datetime', 'sin_conexion_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Venta $v) {
            $v->folio ??= (int) DB::table('ventas')->where('taller_id', $v->taller_id ?? Taller::actualId())->max('folio') + 1;
            $v->token ??= \Illuminate\Support\Str::random(32);
            if (SinConexion::activa()) {
                SinConexion::marcar($v);
                // va en el mismo turno que su cobro; la hora en que se hizo queda en sin_conexion_at
                $v->created_at = SinConexion::fechaDeCobro();
            }
        });
    }

    public function locatario(): BelongsTo
    {
        return $this->belongsTo(Locatario::class);
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(VentaDetalle::class);
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Lo que vale la venta después de devoluciones. */
    public function getNetoAttribute(): float
    {
        return round((float) $this->total - (float) $this->devuelto, 2);
    }

    /** Lo que falta por pagar (ventas a crédito). */
    public function getSaldoAttribute(): float
    {
        if ($this->estatus === self::CANCELADA) {
            return 0.0;
        }
        return max(0, round($this->neto - (float) $this->pagado, 2));
    }

    public function scopeConSaldo(Builder $q): Builder
    {
        return $q->where('estatus', self::PENDIENTE);
    }

    public function getCambioAttribute(): float
    {
        if ($this->recibido === null) {
            return 0.0;
        }
        // en pago mixto el cambio sale solo de la parte en efectivo
        $base = $this->metodo === self::MIXTO ? ($this->desglose()[self::EFECTIVO] ?? 0) : (float) $this->total;

        return max(0, round((float) $this->recibido - $base, 2));
    }

    /**
     * Cuánto se pagó con cada forma al cobrar (sin abonos ni devoluciones posteriores).
     *
     * @return array<string, float>
     */
    public function desglose(): array
    {
        if ($this->metodo !== self::MIXTO) {
            return in_array($this->metodo, self::METODOS, true) ? [$this->metodo => (float) $this->total] : [];
        }

        return $this->pagos->filter(fn (Pago $p) => (float) $p->monto > 0 && str_starts_with((string) $p->concepto, 'Venta'))
            ->groupBy('metodo')->map(fn ($g) => round((float) $g->sum('monto'), 2))->all();
    }

    /** Forma de pago para el ticket: "Efectivo", o en mixto "Efectivo $300.00 + Tarjeta $500.00". */
    public function formaDePago(): string
    {
        $texto = fn (string $m) => ucfirst(mb_strtolower($m));
        if ($this->metodo !== self::MIXTO) {
            return $texto($this->metodo);
        }

        return collect($this->desglose())->map(fn ($monto, $m) => $texto($m).' '.dinero($monto))->implode(' + ');
    }

    public function getGananciaAttribute(): float
    {
        return round($this->neto - $this->detalles->sum(fn ($d) => ($d->cantidad - $d->devuelto) * (float) $d->costo), 2);
    }
}
