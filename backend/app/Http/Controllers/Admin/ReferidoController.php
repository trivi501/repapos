<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AjusteSistema;
use App\Models\SuscripcionPago;
use App\Models\Taller;
use Illuminate\Http\Request;

/**
 * Panel del dueño del sistema: los talleres que recomiendan RepaPOS, a quién trajeron,
 * cuánto les toca de lo que pagan sus recomendados y qué ya se les pagó.
 */
class ReferidoController extends Controller
{
    public function index()
    {
        $comisiones = SuscripcionPago::whereNotNull('comision_taller_id')
            ->with('taller:id,nombre')
            ->latest('id')
            ->get(['id', 'taller_id', 'plan', 'importe', 'moneda', 'created_at', 'comision_taller_id', 'comision_porcentaje', 'comision_importe', 'comision_pagada_at']);
        $porTaller = $comisiones->groupBy('comision_taller_id');

        $recomendadores = Taller::query()
            ->whereHas('referidos')
            ->orWhereIn('id', $porTaller->keys())
            ->with(['referidos' => fn ($q) => $q->select('id', 'nombre', 'estado', 'prueba_hasta', 'pagado_hasta', 'referido_por_id', 'created_at')->orderByDesc('id')])
            ->get(['id', 'nombre', 'whatsapp', 'codigo_referido', 'comision_porcentaje'])
            ->map(function (Taller $t) use ($porTaller) {
                $suyas = $porTaller->get($t->id, collect());

                return [
                    'id' => $t->id,
                    'nombre' => $t->nombre,
                    'whatsapp' => $t->whatsapp,
                    'codigo' => $t->codigo_referido,
                    'porcentaje' => $t->porcentajeComision(),
                    'porcentaje_especial' => $t->comision_porcentaje !== null,
                    'referidos' => $t->referidos->map(fn (Taller $r) => [
                        'id' => $r->id, 'nombre' => $r->nombre, 'estado' => $r->estado, 'estado_texto' => $r->estadoTexto(),
                        'vigente' => $r->vigente(), 'created_at' => $r->created_at?->toIso8601String(),
                    ])->values(),
                    'totales' => static::totales($suyas),
                ];
            })
            // primero a quien más se le debe
            ->sortByDesc(fn ($r) => collect($r['totales'])->sum('pendiente'))
            ->values();

        return response()->json([
            'porcentaje' => AjusteSistema::comisionReferidos(),
            'totales' => static::totales($comisiones),
            'recomendadores' => $recomendadores,
            'comisiones' => $comisiones->take(300)->map(fn (SuscripcionPago $p) => [
                'id' => $p->id,
                'fecha' => $p->created_at?->toIso8601String(),
                'pago_de' => $p->taller?->nombre,
                'plan' => $p->plan,
                'importe' => $p->importe,
                'moneda' => $p->moneda,
                'para_id' => $p->comision_taller_id,
                'para' => $recomendadores->firstWhere('id', $p->comision_taller_id)['nombre'] ?? '—',
                'porcentaje' => $p->comision_porcentaje,
                'comision' => $p->comision_importe,
                'pagada_at' => $p->comision_pagada_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    /** Cambia el porcentaje general; solo aplica a los pagos que lleguen de aquí en adelante. */
    public function porcentaje(Request $r)
    {
        $d = $r->validate(['porcentaje' => ['required', 'numeric', 'min:0', 'max:100']]);
        AjusteSistema::poner(AjusteSistema::COMISION_REFERIDOS, (string) round((float) $d['porcentaje'], 2));

        return response()->json(['message' => 'Porcentaje general: '.round((float) $d['porcentaje'], 2).' %. Aplica a los pagos que lleguen desde hoy.']);
    }

    /** Marca como pagadas todas las comisiones pendientes de ese taller (ya le entregaste el dinero). */
    public function pagar(Taller $taller)
    {
        $pendientes = SuscripcionPago::where('comision_taller_id', $taller->id)->whereNull('comision_pagada_at');
        $totales = static::totales($pendientes->get());
        abort_if($totales === [], 422, "{$taller->nombre} no tiene comisiones pendientes.");
        $pendientes->update(['comision_pagada_at' => now()]);

        $texto = collect($totales)->map(fn ($t) => '$'.number_format($t['pendiente'], 2).' '.$t['moneda'])->join(' y ');

        return response()->json(['message' => "Comisiones de {$taller->nombre} marcadas como pagadas: {$texto}."]);
    }

    /** Lo generado, lo pagado y lo pendiente, por moneda. */
    private static function totales($comisiones): array
    {
        return collect($comisiones)->groupBy('moneda')->map(fn ($g, $moneda) => [
            'moneda' => $moneda,
            'ganado' => round($g->sum('comision_importe'), 2),
            'pagado' => round($g->whereNotNull('comision_pagada_at')->sum('comision_importe'), 2),
            'pendiente' => round($g->whereNull('comision_pagada_at')->sum('comision_importe'), 2),
        ])->values()->all();
    }
}
