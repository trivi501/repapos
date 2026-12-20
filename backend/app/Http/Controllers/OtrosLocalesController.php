<?php

namespace App\Http\Controllers;

use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Support\OtrosLocales;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Productos vendidos que se consiguieron en otro local: qué se debe, qué ya se pagó y cuánto quedó. */
class OtrosLocalesController extends Controller
{
    public function index(Request $r)
    {
        $d = $r->validate(['desde' => ['nullable', 'date'], 'hasta' => ['nullable', 'date'], 'pendientes' => ['nullable', 'in:true,false,0,1']]);
        $pendientes = $r->boolean('pendientes');
        $desde = Carbon::parse($d['desde'] ?? today())->startOfDay();
        $hasta = Carbon::parse($d['hasta'] ?? today())->startOfDay();
        if ($hasta->lt($desde)) {
            $hasta = $desde->copy();
        }
        // la ganancia solo la ve el dueño
        $verGanancia = $r->user()->can('ordenes.ver_costos');

        $filas = VentaDetalle::deOtroLocal()->with('venta')
            // "por pagar": todo lo que se debe, sin importar la fecha
            ->when($pendientes, fn ($q) => $q->sinLiquidar(), fn ($q) => $q->whereHas('venta',
                fn ($v) => $v->where('created_at', '>=', $desde)->where('created_at', '<', $hasta->copy()->addDay())))
            ->orderByDesc('id')->get()
            ->map(function (VentaDetalle $x) use ($verGanancia) {
                $costo = round($x->vendidas * (float) $x->costo, 2);

                return [
                    'id' => $x->id, 'venta_id' => $x->venta_id, 'folio' => $x->venta->folio, 'fecha' => $x->venta->created_at,
                    'cancelada' => $x->venta->estatus === Venta::CANCELADA,
                    'local' => $x->local_origen, 'nombre' => $x->nombre, 'piezas' => $x->vendidas, 'costo' => $costo,
                    'debe' => $x->debe_local, 'pagado_at' => $x->pagado_local_at, 'de_caja' => $x->salida_id !== null,
                ] + ($verGanancia ? ['cobrado' => $x->cobrado, 'ganancia' => round($x->cobrado - $costo, 2)] : []);
            });

        return response()->json([
            'desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString(),
            'locales' => $filas->groupBy('local')->map(fn ($g, $local) => [
                'local' => $local, 'debe' => round($g->sum('debe'), 2), 'productos' => $g->values(),
            ])->sortByDesc('debe')->values(),
            'resumen' => ['costo' => round($filas->sum('costo'), 2), 'debe' => round($filas->sum('debe'), 2)]
                + ($verGanancia ? ['cobrado' => round($filas->sum('cobrado'), 2), 'ganancia' => round($filas->sum('ganancia'), 2)] : []),
        ]);
    }

    public function liquidar(Request $r)
    {
        $d = $r->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'forma' => ['required', Rule::in(OtrosLocales::FORMAS)],
        ]);
        try {
            $p = OtrosLocales::liquidar($d['ids'], $d['forma']);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => $p['monto'] < 0
            ? "{$p['local']} regresó ".dinero(-$p['monto']).'. Cuenta saldada.'
            : "Pago a {$p['local']} por ".dinero($p['monto']).($d['forma'] === 'caja' ? ' (salió de la caja).' : ' registrado.')]);
    }

    public function deshacer(int $detalle)
    {
        $renglon = VentaDetalle::deOtroLocal()->findOrFail($detalle);
        try {
            OtrosLocales::deshacer($renglon);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Volvió a quedar pendiente de pago.']);
    }
}
