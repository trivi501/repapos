<?php

namespace App\Http\Controllers;

use App\Support\MercadoPago;
use Illuminate\Http\Request;

/** Mercado Pago avisa aquí de los pagos. Si algo falla responde error y Mercado Pago lo vuelve a intentar. */
class MercadoPagoAvisoController extends Controller
{
    public function __invoke(Request $r)
    {
        if (MercadoPago::configurado()) {
            $tipo = $r->input('type', $r->input('topic'));
            $id = $r->input('data.id', $r->input('data_id', $r->input('id')));
            if (is_string($tipo) && is_scalar($id)) {
                MercadoPago::aviso($tipo, (string) $id);
            }
        }

        return response()->json(['recibido' => true]);
    }
}
