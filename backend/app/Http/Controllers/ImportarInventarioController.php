<?php

namespace App\Http\Controllers;

use App\Support\ImportadorInventario;
use App\Support\LectorHojas;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Importar inventario desde Excel o CSV en dos pasos: vista previa (no guarda nada) y confirmar
 * (se vuelve a mandar el mismo archivo). Todo queda en el taller y la sucursal actuales.
 */
class ImportarInventarioController extends Controller
{
    private function leer(Request $r): array
    {
        $r->validate([
            'archivo' => ['required', 'file', 'max:5120'],
            'categoria' => ['nullable', 'string', 'max:100'],
        ], ['archivo.max' => 'El archivo pesa más de 5 MB.']);
        $archivo = $r->file('archivo');
        $ext = strtolower($archivo->getClientOriginalExtension());
        if (! in_array($ext, ['xlsx', 'csv', 'txt'], true)) {
            throw new RuntimeException($ext === 'xls'
                ? 'Los .xls antiguos no se pueden leer: ábrelo en Excel y guárdalo como .xlsx.'
                : 'Sube un archivo de Excel (.xlsx) o .csv.');
        }

        return LectorHojas::leer($archivo->getRealPath(), $ext);
    }

    public function vistaPrevia(Request $r)
    {
        try {
            return response()->json((new ImportadorInventario)->analizar($this->leer($r), (string) $r->input('categoria', 'Pantallas')));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function importar(Request $r)
    {
        try {
            $c = (new ImportadorInventario)->importar($this->leer($r), (string) $r->input('categoria', 'Pantallas'));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $partes = array_filter([
            $c['nuevos'] ? "{$c['nuevos']} producto(s) nuevo(s)" : '',
            $c['actualizados'] ? "{$c['actualizados']} actualizado(s)" : '',
            $c['iguales'] ? "{$c['iguales']} sin cambios" : '',
            $c['omitidos'] ? "{$c['omitidos']} con errores no se importaron" : '',
        ]);

        return response()->json(['message' => 'Inventario importado: ' . implode(', ', $partes) . '.', 'resumen' => $c]);
    }
}
