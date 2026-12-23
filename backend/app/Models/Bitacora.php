<?php

namespace App\Models;

use App\Models\Concerns\DelTaller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Renglón de la bitácora: quién hizo algo delicado, cuándo y en qué sucursal. No se edita ni se borra.
 * Se ven todas las sucursales del taller (no lleva el filtro por sucursal).
 */
class Bitacora extends Model
{
    use DelTaller;

    public const UPDATED_AT = null;

    protected $table = 'bitacora';

    protected $fillable = ['sucursal_id', 'user_id', 'tipo', 'descripcion', 'datos', 'ip'];

    protected function casts(): array
    {
        return ['datos' => 'array', 'created_at' => 'datetime'];
    }

    // tipos de evento (los textos salen en el filtro de la pantalla)
    public const TIPOS = [
        'sesion' => 'Entrada al sistema',
        'venta_cancelada' => 'Venta cancelada',
        'devolucion' => 'Devolución',
        'caja' => 'Caja y cortes',
        'salida' => 'Salida de dinero',
        'ajuste' => 'Ajuste de inventario',
        'traspaso' => 'Traspaso',
        'precio' => 'Cambio de precio o costo',
        'borrado' => 'Borrado',
        'usuarios' => 'Usuarios y roles',
        'sin_conexion' => 'Hecho sin conexión: revisar',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class)->withoutGlobalScopes();
    }

    /**
     * Deja constancia de algo delicado. Toma el usuario, su taller y su sucursal de la sesión;
     * al entrar al sistema todavía no hay sesión, así que se pasa el usuario.
     */
    public static function registrar(string $tipo, string $descripcion, array $datos = [], ?User $usuario = null): void
    {
        $usuario ??= auth()->user();
        $tallerId = $usuario?->taller_id;
        if (! $tallerId) {
            return; // el dueño del sistema sin taller: no hay bitácora a la que escribir
        }
        $b = new static([
            'sucursal_id' => auth()->check() ? Sucursal::actualId() : $usuario->sucursal_id,
            'user_id' => $usuario->id, 'tipo' => $tipo, 'descripcion' => mb_substr($descripcion, 0, 500),
            'datos' => $datos ?: null, 'ip' => request()?->ip(),
        ]);
        $b->taller_id = $tallerId;
        $b->save();
    }
}
