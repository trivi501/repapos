<?php

namespace App\Http\Controllers;

use App\Models\OrdenReparacion;
use App\Models\Sucursal;
use App\Models\Telefono;
use App\Models\User;
use App\Models\Venta;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Cuánto dejó cada sucursal: lo vendido menos lo que costó. Solo lo ve el administrador del taller.
 * Se cuenta igual que la ganancia del corte: ventas del periodo sin las canceladas, reparaciones terminadas
 * y teléfonos de locatarios entregados. No descuenta los gastos del local (renta, sueldos: Salidas de dinero).
 */
class GananciaSucursalController extends Controller
{
    private const TIPOS = ['ventas', 'reparaciones', 'telefonos'];

    public function index(Request $r)
    {
        abort_unless($r->user()->hasRole(User::ROL_ADMIN) || $r->user()->esSuperadmin(), 403, 'Solo el administrador puede ver la ganancia por sucursal.');

        $d = $r->validate(['desde' => ['nullable', 'date'], 'hasta' => ['nullable', 'date']]);
        $desde = Carbon::parse($d['desde'] ?? today()->startOfMonth())->startOfDay();
        $hasta = Carbon::parse($d['hasta'] ?? today())->startOfDay();
        if ($hasta->lt($desde)) {
            $hasta = $desde->copy();
        }
        $fin = $hasta->copy()->addDay();   // exclusivo

        $cero = ['cantidad' => 0, 'vendido' => 0.0, 'costo' => 0.0, 'ganancia' => 0.0, 'sin_costo' => 0];
        $cuentas = [];
        $sumar = function (int $sucursal, string $tipo, float $ganancia, float $costo, bool $sinCosto) use (&$cuentas, $cero) {
            $c = $cuentas[$sucursal][$tipo] ?? $cero;
            $cuentas[$sucursal][$tipo] = [
                'cantidad' => $c['cantidad'] + 1,
                'vendido' => round($c['vendido'] + $ganancia + $costo, 2),
                'costo' => round($c['costo'] + $costo, 2),
                'ganancia' => round($c['ganancia'] + $ganancia, 2),
                'sin_costo' => $c['sin_costo'] + (int) $sinCosto,
            ];
        };

        // todas las sucursales del taller, no solo en la que se está trabajando (el filtro por taller se queda)
        Venta::withoutGlobalScope('sucursal')->with('detalles')->where('estatus', '!=', Venta::CANCELADA)
            ->where('created_at', '>=', $desde)->where('created_at', '<', $fin)->lazyById()
            ->each(fn (Venta $v) => $sumar($v->sucursal_id, 'ventas', $v->ganancia, round($v->neto - $v->ganancia, 2),
                $v->detalles->contains(fn ($x) => (float) $x->costo <= 0 && $x->cantidad > $x->devuelto)));

        OrdenReparacion::withoutGlobalScope('sucursal')->where('terminado_at', '>=', $desde)->where('terminado_at', '<', $fin)->lazyById()
            ->each(function (OrdenReparacion $o) use ($sumar) {
                $costo = round((float) $o->costo_refaccion + (float) $o->costo_mano_obra + (float) $o->costo_mano_externa, 2);
                $sumar($o->sucursal_id, 'reparaciones', $o->ganancia, $costo, $o->ganancia > 0
                    && $o->costo_refaccion === null && $o->costo_mano_obra === null && $o->costo_mano_externa === null);
            });

        Telefono::withoutGlobalScope('sucursal')->where('entregado', true)
            ->where('fecha_entrega', '>=', $desde)->where('fecha_entrega', '<', $fin)->lazyById()
            ->each(fn (Telefono $t) => $sumar($t->sucursal_id, 'telefonos', $t->ganancia, (float) $t->costo, $t->ganancia > 0 && $t->costo === null));

        $total = fn (array $partes) => collect(['vendido', 'costo', 'ganancia', 'sin_costo'])
            ->mapWithKeys(fn ($k) => [$k => round(array_sum(array_column($partes, $k)), 2)])->all();

        $sucursales = Sucursal::orderBy('id')->get()
            // un almacén no vende: solo sale si tuvo movimiento
            ->reject(fn (Sucursal $s) => $s->es_almacen && ! isset($cuentas[$s->id]))
            ->map(fn (Sucursal $s) => ['id' => $s->id, 'nombre' => $s->nombre] + $total($cuentas[$s->id] ?? [])
                + ['partes' => collect(self::TIPOS)->filter(fn ($t) => isset($cuentas[$s->id][$t]))
                    ->map(fn ($t) => ['tipo' => $t] + $cuentas[$s->id][$t])->values()])
            ->sortByDesc('ganancia')->values();

        return response()->json([
            'desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString(),
            'sucursales' => $sucursales, 'total' => $total($sucursales->all()),
        ]);
    }
}
