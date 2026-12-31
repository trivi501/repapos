<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ClienteController extends Controller
{
    public function index(Request $request)
    {
        $clientes = Cliente::query()
            ->with('referidoPor:id,nombre,apellido')
            ->withCount('referidos')
            ->when($request->query('buscar'), function ($query, $buscar) {
                $query->where(function ($q) use ($buscar) {
                    $q->where('nombre', 'like', "%{$buscar}%")
                        ->orWhere('apellido', 'like', "%{$buscar}%")
                        ->orWhere('telefono', 'like', "%{$buscar}%")
                        ->orWhere('email', 'like', "%{$buscar}%");
                });
            })
            ->orderBy('nombre')
            ->paginate($request->integer('por_pagina', 15));

        return response()->json($clientes);
    }

    /** Reglas del cliente; quien lo recomendó es otro cliente del taller (no él mismo) o solo un nombre. */
    private function reglas(Request $request, ?Cliente $cliente = null): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'apellido' => ['nullable', 'string', 'max:255'],
            'telefono' => ['required', 'string', 'max:20'],
            'telefono2' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'notas' => ['nullable', 'string'],
            'referido_por_id' => ['nullable', 'integer',
                Rule::exists('clientes', 'id')->where('taller_id', $request->user()->taller_id),
                $cliente ? Rule::notIn([$cliente->id]) : 'integer'],
            'referido_por_nombre' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function store(Request $request)
    {
        $datos = $request->validate($this->reglas($request), self::MENSAJES);

        $cliente = Cliente::create($this->normalizar($datos));

        return response()->json($cliente->load('referidoPor:id,nombre,apellido'), 201);
    }

    public function show(Cliente $cliente)
    {
        return response()->json($cliente->load(['equipos', 'ordenesReparacion', 'referidoPor:id,nombre,apellido', 'referidos:id,nombre,apellido,telefono,referido_por_id,created_at']));
    }

    public function update(Request $request, Cliente $cliente)
    {
        $datos = $request->validate($this->reglas($request, $cliente), self::MENSAJES);

        $cliente->update($this->normalizar($datos));

        return response()->json($cliente->load('referidoPor:id,nombre,apellido'));
    }

    public function destroy(Cliente $cliente)
    {
        \App\Models\Bitacora::registrar('borrado', "Borró al cliente {$cliente->nombre} {$cliente->apellido}"
            .($cliente->telefono ? " (tel. {$cliente->telefono})" : '').'.', ['cliente_id' => $cliente->id]);
        $cliente->delete();

        return response()->json(null, 204);
    }

    /**
     * Referidos: los clientes que llegaron recomendados (del más nuevo al más viejo) y quién recomienda más.
     * ?desde=&hasta= (fechas de alta) acotan el periodo.
     */
    public function referidos(Request $request)
    {
        $r = $request->validate(['desde' => ['nullable', 'date'], 'hasta' => ['nullable', 'date']]);
        $desde = isset($r['desde']) ? Carbon::parse($r['desde'])->startOfDay() : null;
        $hasta = isset($r['hasta']) ? Carbon::parse($r['hasta'])->endOfDay() : null;

        $referidos = Cliente::query()
            ->with('referidoPor:id,nombre,apellido,telefono')
            ->withCount('ordenesReparacion')
            ->where(fn ($q) => $q->whereNotNull('referido_por_id')->orWhere(fn ($q) => $q->whereNotNull('referido_por_nombre')->where('referido_por_nombre', '!=', '')))
            ->when($desde, fn ($q) => $q->where('created_at', '>=', $desde))
            ->when($hasta, fn ($q) => $q->where('created_at', '<=', $hasta))
            ->latest()
            ->limit(500)
            ->get(['id', 'nombre', 'apellido', 'telefono', 'referido_por_id', 'referido_por_nombre', 'created_at']);

        // quién recomienda más: por cliente del taller o, si no está dado de alta, por el nombre escrito
        $ranking = $referidos
            ->groupBy(fn (Cliente $c) => $c->referido_por_id ? 'c'.$c->referido_por_id : 'n'.mb_strtolower(trim($c->referido_por_nombre)))
            ->map(function ($grupo) {
                $primero = $grupo->first();
                $quien = $primero->referidoPor;

                return [
                    'cliente_id' => $quien?->id,
                    'nombre' => $quien ? $quien->nombre_completo : trim($primero->referido_por_nombre),
                    'telefono' => $quien?->telefono,
                    'total' => $grupo->count(),
                    'ultimo' => $grupo->max('created_at')?->toIso8601String(),
                ];
            })
            ->sortByDesc('total')
            ->values();

        return response()->json([
            'referidos' => $referidos->map(fn (Cliente $c) => [
                'id' => $c->id,
                'nombre' => $c->nombre_completo,
                'telefono' => $c->telefono,
                'created_at' => $c->created_at?->toIso8601String(),
                'reparaciones' => $c->ordenes_reparacion_count,
                'recomendo' => $c->referidoPor
                    ? ['cliente_id' => $c->referidoPor->id, 'nombre' => $c->referidoPor->nombre_completo]
                    : ['cliente_id' => null, 'nombre' => trim($c->referido_por_nombre)],
            ]),
            'ranking' => $ranking,
        ]);
    }

    private const MENSAJES = ['referido_por_id.not_in' => 'Un cliente no se puede recomendar a sí mismo.'];

    /** La columna telefono2 no admite nulos: vacío es cadena vacía. Si lo recomendó un cliente, no se guarda el nombre suelto. */
    private function normalizar(array $datos): array
    {
        if (array_key_exists('referido_por_nombre', $datos)) {
            $datos['referido_por_nombre'] = trim((string) $datos['referido_por_nombre']) ?: null;
        }
        if (! empty($datos['referido_por_id'])) {
            $datos['referido_por_nombre'] = null;
        }

        return ['telefono2' => ''] + array_filter($datos, fn ($v, $k) => $k !== 'telefono2' || $v !== null, ARRAY_FILTER_USE_BOTH);
    }
}
