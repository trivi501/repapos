<?php

namespace App\Support;

use App\Models\Ajuste;

/**
 * Módulos que cada taller decide usar. Los apagados desaparecen del menú: a sus usuarios
 * se les quitan los permisos de ese módulo al iniciar sesión (los datos no se borran).
 */
class Modulos
{
    public const CLAVE = 'modulos_apagados';

    /** clave => [nombre, descripción, prefijos de permisos] */
    public const LISTA = [
        'reparaciones' => ['Reparaciones', 'Órdenes de servicio de clientes, clientes y equipos.', ['ordenes.', 'clientes.', 'equipos.']],
        'telefonos' => ['Teléfonos de locatarios', 'Trabajos de locatarios, resumen por locatario y saldos a favor.', ['telefonos.', 'resumen.', 'saldos.']],
        'consolas' => ['Recepción de consolas', 'Nota de recepción de consolas en PDF, con firma, para imprimir y mandar por WhatsApp.', ['consolas.']],
        'ventas' => ['Punto de venta', 'Nueva venta y ventas del día.', ['ventas.']],
        'inventario' => ['Inventario de piezas', 'Catálogo, existencias, entradas, ajustes y kárdex.', ['inventario.']],
        'autocontestador' => ['Autocontestador de piezas', 'Contesta si hay una pieza en existencia (necesita el inventario).', []],
        'caja' => ['Caja', 'Abrir y cerrar caja, cortes y salidas de dinero.', ['cortes.', 'salidas.']],
    ];

    /** @return string[] */
    public static function apagados(int $tallerId): array
    {
        $apagados = array_values(array_intersect(array_keys(self::LISTA),
            array_filter(explode(',', Ajuste::valorDe($tallerId, self::CLAVE)))));
        // sin inventario no hay de dónde contestar
        if (in_array('inventario', $apagados, true) && ! in_array('autocontestador', $apagados, true)) {
            $apagados[] = 'autocontestador';
        }

        return $apagados;
    }

    /** @return string[] */
    public static function encendidos(int $tallerId): array
    {
        return array_values(array_diff(array_keys(self::LISTA), static::apagados($tallerId)));
    }

    /** Quita de la lista los permisos de los módulos apagados. */
    public static function filtrarPermisos(int $tallerId, iterable $permisos): array
    {
        $prefijos = [];
        foreach (static::apagados($tallerId) as $m) {
            array_push($prefijos, ...self::LISTA[$m][2]);
        }

        return array_values(array_filter(collect($permisos)->all(),
            fn ($p) => ! array_filter($prefijos, fn ($pre) => str_starts_with($p, $pre))));
    }
}
