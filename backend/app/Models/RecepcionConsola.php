<?php

namespace App\Models;

use App\Models\Concerns\DelTaller;
use App\Models\Concerns\DeSucursal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Consola que se recibe para servicio, con su nota (PDF) para imprimir, firmar y mandar por WhatsApp. */
class RecepcionConsola extends Model
{
    use DelTaller, DeSucursal;

    protected $table = 'recepciones_consolas';

    protected $fillable = [
        'cliente', 'telefono', 'servicio', 'modelo_color', 'serie', 'monto', 'anticipo', 'recibio',
        'entrega_con', 'observaciones', 'fecha_entrega', 'garantia', 'entregado_at', 'entrego', 'extras',
    ];

    protected $hidden = ['taller_id', 'firma_ruta'];

    protected function casts(): array
    {
        return ['monto' => 'decimal:2', 'anticipo' => 'decimal:2', 'fecha_entrega' => 'date:Y-m-d', 'entregado_at' => 'datetime', 'firmado_at' => 'datetime', 'extras' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (RecepcionConsola $r) {
            $r->folio ??= (int) DB::table('recepciones_consolas')->where('taller_id', $r->taller_id ?? Taller::actualId())->max('folio') + 1;
            $r->token ??= Str::random(32);
        });
    }

    public function taller(): BelongsTo
    {
        return $this->belongsTo(Taller::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getRestaAttribute(): float
    {
        return max(0, (float) $this->monto - (float) $this->anticipo);
    }
}
