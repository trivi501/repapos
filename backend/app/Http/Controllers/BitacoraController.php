<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Bitácora del taller: quién hizo algo delicado, cuándo y en qué sucursal (de todas las sucursales). */
class BitacoraController extends Controller
{
    public function index(Request $r)
    {
        $d = $r->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date'],
            'user_id' => ['nullable', 'integer'],
            'sucursal_id' => ['nullable', 'integer'],
            'tipo' => ['nullable', Rule::in(array_keys(Bitacora::TIPOS))],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $verCostos = $r->user()->can('ordenes.ver_costos');

        $pagina = Bitacora::query()
            ->with(['user:id,name', 'sucursal:id,nombre'])
            ->when($d['desde'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v.' 00:00:00'))
            ->when($d['hasta'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))
            ->when($d['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($d['sucursal_id'] ?? null, fn ($q, $v) => $q->where('sucursal_id', $v))
            ->when($d['tipo'] ?? null, fn ($q, $v) => $q->where('tipo', $v))
            ->when($d['q'] ?? null, fn ($q, $v) => $q->where('descripcion', 'like', '%'.addcslashes($v, '%_\\').'%'))
            ->orderByDesc('id')
            ->paginate(50);

        $pagina->getCollection()->transform(fn (Bitacora $b) => [
            'id' => $b->id,
            'fecha' => $b->created_at,
            'tipo' => $b->tipo,
            'tipo_texto' => Bitacora::TIPOS[$b->tipo] ?? $b->tipo,
            // el costo solo con cifras para quien ve costos (el gerente no)
            'descripcion' => $b->descripcion.($verCostos && isset($b->datos['costo_antes'])
                ? ' '.dinero($b->datos['costo_antes']).' → '.dinero($b->datos['costo_despues']) : ''),
            'usuario' => $b->user?->name,
            'sucursal' => $b->sucursal?->nombre,
            'ip' => $b->ip,
        ]);

        return response()->json([
            'registros' => $pagina,
            'tipos' => collect(Bitacora::TIPOS)->map(fn ($t, $k) => ['valor' => $k, 'texto' => $t])->values(),
            'usuarios' => User::where('taller_id', $r->user()->taller_id)->orderBy('name')->get(['id', 'name']),
            'sucursales' => Sucursal::orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }
}
