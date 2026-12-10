<?php

namespace App\Http\Controllers;

use App\Models\OrdenReparacion;
use App\Models\RecepcionConsola;
use App\Support\Firmas;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Firma de enterado: página pública (enlace de WhatsApp) y quitar la firma desde el sistema. */
class FirmaController extends Controller
{
    public function show(string $tipo, string $token)
    {
        $m = Firmas::buscar($tipo, $token);
        abort_unless($m, 404);

        return response()->json(Firmas::resumen($tipo, $m));
    }

    public function guardar(Request $r, string $tipo, string $token)
    {
        $m = Firmas::buscar($tipo, $token);
        abort_unless($m, 404);
        $d = $r->validate([
            'firma' => ['required', 'string', 'max:800000'],
            'nombre' => ['required', 'string', 'max:150'],
            'acepto' => ['accepted'],
        ], ['acepto.accepted' => 'Marca que estás de acuerdo para poder firmar.', 'nombre.required' => 'Escribe tu nombre.']);
        // lo que ya se firmó no lo cambia quien tenga el enlace; en el taller se puede quitar para volver a firmar
        if ($m->firmado_at) {
            return response()->json(['message' => 'Esta nota ya está firmada.'], 422);
        }
        try {
            Firmas::guardar($m, $tipo, $d['firma'], $d['nombre']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => '¡Gracias! Tu firma quedó guardada.'] + Firmas::resumen($tipo, $m->fresh()));
    }

    public function quitarOrden(OrdenReparacion $orden)
    {
        Firmas::quitar($orden);

        return response()->json(['message' => 'Se quitó la firma; el cliente puede volver a firmar.']);
    }

    public function quitarConsola(RecepcionConsola $consola)
    {
        Firmas::quitar($consola);

        return response()->json(['message' => 'Se quitó la firma; el cliente puede volver a firmar.']);
    }
}
