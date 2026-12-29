<?php

namespace App\Models;

use App\Models\Concerns\DelTaller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un mensaje de WhatsApp del taller. Los que manda el sistema quedan registrados aunque fallen; los que llegan
 * (y los que se mandan desde el teléfono) se guardan cuando Evolution avisa. Juntos por número forman los chats.
 */
class WhatsappMensaje extends Model
{
    use DelTaller;

    public const ENVIADO = 'enviado';
    public const FALLIDO = 'fallido';
    public const RECIBIDO = 'recibido';
    public const PLANTILLA = 'plantilla';
    public const TEXTO = 'texto';
    public const SALIENTE = 'saliente';
    public const ENTRANTE = 'entrante';

    protected $table = 'whatsapp_mensajes';

    protected $fillable = ['sucursal_id', 'telefono', 'direccion', 'nombre', 'tipo', 'texto', 'estado', 'error', 'meta_id', 'user_id', 'leido_at'];

    protected function casts(): array
    {
        return ['leido_at' => 'datetime'];
    }

    /**
     * El mismo número siempre igual, para juntar el chat: solo dígitos y, en México, sin el "1" de celular
     * que WhatsApp agrega (5215512345678 = 525512345678).
     */
    public static function claveTelefono(string $numero): string
    {
        $d = preg_replace('/\D/', '', $numero);

        return strlen($d) === 13 && str_starts_with($d, '521') ? '52'.substr($d, 3) : $d;
    }

    /** Los de un solo número: el general del taller (null) o el propio de una sucursal. */
    public function scopeDeLinea(Builder $q, ?int $linea): void
    {
        $linea ? $q->where('whatsapp_mensajes.sucursal_id', $linea) : $q->whereNull('whatsapp_mensajes.sucursal_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
