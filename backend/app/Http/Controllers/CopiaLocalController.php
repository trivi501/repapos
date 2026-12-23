<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Equipo;
use App\Models\OrdenReparacion;
use App\Models\RecepcionConsola;
use App\Models\Telefono;
use App\Models\Venta;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Copia para trabajar sin internet en la app de Android: los mismos datos que el usuario ya ve en pantalla
 * (su taller, su sucursal y sus permisos; sin costos si no los puede ver). Nunca lleva PIN, patrón ni contraseñas.
 */
class CopiaLocalController extends Controller
{
    /** Recurso => permiso para verlo (los mismos de sus pantallas). */
    public const RECURSOS = [
        'clientes' => 'clientes.ver', 'equipos' => 'equipos.ver', 'ordenes' => 'ordenes.ver',
        'telefonos' => 'telefonos.ver', 'ventas' => 'ventas.ver', 'consolas' => 'consolas.ver',
    ];

    /** Lo que nunca sale en la copia, venga donde venga. */
    private const SECRETOS = ['patron_desbloqueo', 'pin', 'bloqueo_valor', 'bloqueo_pin', 'firma_imagen', 'firma_ruta', 'password', 'remember_token'];

    private const COSTOS = ['costo', 'costo_unitario', 'ganancia', 'gasto', ...OrdenReparacion::COSTOS_INTERNOS];

    public function __invoke(Request $r, string $recurso)
    {
        $r->validate(['desde' => ['nullable', 'date'], 'por_pagina' => ['nullable', 'integer', 'min:1', 'max:200']]);
        // dos minutos de margen: lo que se estaba guardando durante la copia anterior también entra
        $desde = $r->filled('desde') ? Carbon::parse($r->input('desde'))->setTimezone(config('app.timezone'))->subMinutes(2) : null;
        $hora = now()->toIso8601String();
        [$q, $relaciones, $formato] = $this->consulta($recurso);
        $tabla = $q->getModel()->getTable();
        $ids = $r->integer('page', 1) === 1 ? (clone $q)->pluck("{$tabla}.id") : null;

        if ($desde) {
            // también cuenta como cambio que se movió un pago, el cliente o el equipo
            $q->where(function (Builder $w) use ($desde, $relaciones, $tabla) {
                $w->where("{$tabla}.updated_at", '>=', $desde);
                foreach ($relaciones as $rel) {
                    if (! $w->getModel()->{$rel}()->getRelated()->usesTimestamps()) {
                        continue;
                    }
                    $w->orWhereHas($rel, fn ($x) => $x->where($x->getModel()->getTable().'.updated_at', '>=', $desde));
                }
            });
        }
        $pagina = $q->with($relaciones)->orderBy("{$tabla}.id")->paginate($r->integer('por_pagina', 100));
        $costos = $r->user()->can('ordenes.ver_costos');

        return response()->json([
            'data' => $pagina->getCollection()->map(fn ($m) => self::limpiar(json_decode(json_encode($formato($m)), true), $costos))->values(),
            'current_page' => $pagina->currentPage(),
            'last_page' => $pagina->lastPage(),
            'total' => $pagina->total(),
            // todos los que siguen existiendo: lo que la tablet tenga de más ya se borró
            ...($ids !== null ? ['ids' => $ids] : []),
            'hora' => $hora,
        ]);
    }

    /** @return array{0: Builder, 1: array<int, string>, 2: callable} */
    private function consulta(string $recurso): array
    {
        $ordenes = app(OrdenReparacionController::class);
        $telefonos = app(TelefonoController::class);
        $ventas = app(VentaController::class);
        $consolas = app(RecepcionConsolaController::class);

        return match ($recurso) {
            'clientes' => [Cliente::query(), [], fn (Cliente $c) => $c],
            'equipos' => [Equipo::query(), ['cliente'], fn (Equipo $e) => $e],
            // taller y sucursal: para armar los mensajes sin preguntar por cada orden
            'ordenes' => [OrdenReparacion::query()->with('taller', 'sucursal'), ['cliente', 'equipo', 'tecnico', 'fotos', 'pagos', 'refacciones'], fn (OrdenReparacion $o) => $ordenes->paraCopia($o)],
            'telefonos' => [Telefono::query()->with('taller'), ['locatario', 'pagos'], fn (Telefono $t) => $telefonos->paraCopia($t)],
            'ventas' => [Venta::query(), ['detalles', 'user', 'pagos'], fn (Venta $v) => $ventas->ficha($v)],
            'consolas' => [RecepcionConsola::query(), [], fn (RecepcionConsola $c) => $consolas->conEnlaces($c)],
            default => abort(404),
        };
    }

    /** Quita los datos sensibles en cualquier nivel (el equipo dentro de la orden, el cliente dentro del equipo…). */
    public static function limpiar(array $datos, bool $costos): array
    {
        $fuera = array_flip($costos ? self::SECRETOS : [...self::SECRETOS, ...self::COSTOS]);
        $limpio = [];
        foreach ($datos as $k => $v) {
            if (is_string($k) && isset($fuera[$k])) {
                continue;
            }
            $limpio[$k] = is_array($v) ? self::limpiar($v, $costos) : $v;
        }

        return $limpio;
    }
}
