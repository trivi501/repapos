<?php

namespace App\Http\Controllers;

use App\Models\OrdenReparacion;
use App\Models\RecepcionConsola;
use App\Models\Venta;
use App\Support\Documentos;
use App\Support\Personalizacion;
use Illuminate\Http\Request;

/** Personalizar documentos y formularios del taller, con vista previa del PDF antes de guardar. */
class PersonalizacionController extends Controller
{
    /** Lo usan los formularios (cualquier usuario del taller) y la pantalla de personalizar. */
    public function show()
    {
        return response()->json(Personalizacion::todo());
    }

    public function update(Request $r)
    {
        $r->validate(['documentos' => ['nullable', 'array'], 'formularios' => ['nullable', 'array'], 'colores' => ['nullable', 'array']]);
        Personalizacion::guardar($r->only(['documentos', 'formularios', 'colores']));

        return response()->json(['message' => 'Personalización guardada.'] + Personalizacion::todo());
    }

    /** PDF de muestra con el último documento real y lo que se está editando (sin guardarlo). */
    public function vistaPrevia(Request $r, string $doc)
    {
        abort_unless(array_key_exists($doc, Personalizacion::DOCUMENTOS), 404);
        $r->validate(['documento' => ['nullable', 'array']]);
        Documentos::$vistaPrevia = [$doc => $r->input('documento', [])];

        $pdf = match ($doc) {
            'orden' => ($o = OrdenReparacion::latest('id')->first()) ? Documentos::pdfOrden($o) : null,
            'consola' => ($c = RecepcionConsola::latest('id')->first()) ? Documentos::pdfConsola($c) : null,
            'venta' => ($v = Venta::latest('id')->first()) ? Documentos::pdfVenta($v) : null,
        };
        if (! $pdf) {
            $que = ['orden' => 'una orden de reparación', 'consola' => 'una consola', 'venta' => 'una venta'][$doc];

            return response()->json(['message' => "Para ver la muestra primero registra {$que}."], 422);
        }

        return $pdf->stream("muestra-{$doc}.pdf");
    }
}
