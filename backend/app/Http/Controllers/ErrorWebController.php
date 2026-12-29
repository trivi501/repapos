<?php

namespace App\Http\Controllers;

use App\Support\RegistroErrores;
use Illuminate\Http\Request;

/** La página web avisa aquí de sus errores, con o sin sesión (también puede fallar el login). */
class ErrorWebController extends Controller
{
    public function __invoke(Request $r)
    {
        $d = $r->validate([
            'tipo' => ['required', 'string', 'max:120'],
            'mensaje' => ['required', 'string', 'max:2000'],
            'pantalla' => ['required', 'string', 'max:500'],
            'detalle' => ['nullable', 'string', 'max:10000'],
        ]);
        RegistroErrores::web($d, auth('sanctum')->user(), (string) $r->userAgent());

        return response()->noContent();
    }
}
