<?php

namespace App\Http\Controllers;

use App\Models\Sucursal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SucursalController extends Controller
{
    public function index()
    {
        return response()->json(Sucursal::orderBy('id')->get());
    }

    protected function validar(Request $r): array
    {
        return $r->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'es_almacen' => ['nullable', 'boolean'],
        ]);
    }

    private function campos(array $d): array
    {
        return ['nombre' => trim($d['nombre']), 'direccion' => trim($d['direccion'] ?? ''), 'telefono' => trim($d['telefono'] ?? ''),
            'es_almacen' => (bool) ($d['es_almacen'] ?? false)];
    }

    /** Siempre queda al menos una sucursal de venta: un taller solo con almacenes no podría cobrar. */
    private function quedaUnaDeVenta(?Sucursal $sin = null): bool
    {
        return Sucursal::where('es_almacen', false)->when($sin, fn ($q) => $q->where('id', '!=', $sin->id))->exists();
    }

    private const SIN_VENTA = 'Debe haber al menos una sucursal de venta (que no sea almacén).';

    public function store(Request $r)
    {
        $campos = $this->campos($this->validar($r));
        if ($campos['es_almacen'] && ! $this->quedaUnaDeVenta()) {
            return response()->json(['message' => self::SIN_VENTA], 422);
        }
        $s = Sucursal::create($campos);

        return response()->json(['message' => "Sucursal {$s->nombre} creada.", 'sucursal' => $s], 201);
    }

    public function update(Request $r, Sucursal $sucursal)
    {
        $campos = $this->campos($this->validar($r));
        if ($campos['es_almacen'] && ! $this->quedaUnaDeVenta($sucursal)) {
            return response()->json(['message' => self::SIN_VENTA], 422);
        }
        $sucursal->update($campos);

        return response()->json(['message' => 'Sucursal actualizada.', 'sucursal' => $sucursal]);
    }

    public function destroy(Sucursal $sucursal)
    {
        if (Sucursal::count() <= 1) {
            return response()->json(['message' => 'El taller debe tener al menos una sucursal.'], 422);
        }
        if (! $sucursal->es_almacen && ! $this->quedaUnaDeVenta($sucursal)) {
            return response()->json(['message' => self::SIN_VENTA], 422);
        }
        foreach (['telefonos', 'ordenes_reparacion', 'pagos', 'salidas', 'cortes', 'movimientos', 'ventas'] as $t) {
            if (DB::table($t)->where('sucursal_id', $sucursal->id)->exists()) {
                return response()->json(['message' => "No se puede borrar {$sucursal->nombre}: ya tiene movimientos. Puedes cambiarle el nombre."], 422);
            }
        }
        \App\Support\WhatsAppCloud::olvidar($sucursal->id);
        $sucursal->delete();

        return response()->json(null, 204);
    }
}
