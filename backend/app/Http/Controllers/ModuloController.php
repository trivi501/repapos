<?php

namespace App\Http\Controllers;

use App\Models\Ajuste;
use App\Support\Modulos;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Configuración: qué módulos usa el taller. */
class ModuloController extends Controller
{
    public function index(Request $r)
    {
        $encendidos = Modulos::encendidos($r->user()->taller_id);

        return response()->json(array_map(fn ($clave, $m) => [
            'clave' => $clave, 'nombre' => $m[0], 'descripcion' => $m[1], 'activo' => in_array($clave, $encendidos, true),
        ], array_keys(Modulos::LISTA), Modulos::LISTA));
    }

    public function update(Request $r)
    {
        $d = $r->validate(['activos' => ['present', 'array'], 'activos.*' => [Rule::in(array_keys(Modulos::LISTA))]]);
        Ajuste::poner(Modulos::CLAVE, implode(',', array_diff(array_keys(Modulos::LISTA), $d['activos'])));

        return response()->json(['message' => 'Módulos guardados.']);
    }
}
