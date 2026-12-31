<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Opciones del dueño del sistema, comunes a todos los talleres (p. ej. el porcentaje de los referidos). */
class AjusteSistema extends Model
{
    public const COMISION_REFERIDOS = 'comision_referidos';

    protected $table = 'ajustes_sistema';
    protected $primaryKey = 'clave';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $fillable = ['clave', 'valor'];

    public static function valor(string $clave, string $porDefecto = ''): string
    {
        return static::whereKey($clave)->value('valor') ?? $porDefecto;
    }

    public static function poner(string $clave, string $valor): void
    {
        static::updateOrCreate(['clave' => $clave], ['valor' => $valor]);
    }

    /** Porcentaje general que gana un taller por cada pago de los talleres que recomendó. */
    public static function comisionReferidos(): float
    {
        return (float) static::valor(self::COMISION_REFERIDOS, (string) config('venta.comision_referidos'));
    }
}
