<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un error de la página web o del servidor (de cualquier taller): solo lo ve el dueño del sistema. */
class ErrorSistema extends Model
{
    use MassPrunable;

    public const WEB = 'web';
    public const SERVIDOR = 'servidor';
    public const DIAS = 60;

    protected $table = 'errores';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['talleres' => 'array', 'veces' => 'integer', 'primera_vez' => 'datetime', 'ultima_vez' => 'datetime', 'resuelto_at' => 'datetime'];

    /** Los que ya no se repiten se borran solos. */
    public function prunable(): Builder
    {
        return static::where('ultima_vez', '<', now()->subDays(self::DIAS));
    }

    public function taller(): BelongsTo
    {
        return $this->belongsTo(Taller::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withoutGlobalScopes();
    }
}
