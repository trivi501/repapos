<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una operación que mandó la app de Android, con la respuesta que se le dio: si la repite, se le contesta lo mismo. */
class OperacionApp extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'operaciones_app';

    protected $fillable = ['user_id', 'clave', 'ruta', 'codigo', 'respuesta'];

    protected function casts(): array
    {
        return ['respuesta' => 'encrypted'];
    }
}
