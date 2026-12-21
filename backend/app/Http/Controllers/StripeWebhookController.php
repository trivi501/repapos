<?php

namespace App\Http\Controllers;

use App\Support\Stripe;
use Illuminate\Http\Request;

/** Stripe avisa aquí de los pagos. Si algo falla responde error y Stripe lo vuelve a intentar. */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $r)
    {
        abort_unless(Stripe::firmaValida($r->getContent(), (string) $r->header('Stripe-Signature')), 400, 'Firma no válida.');
        Stripe::procesar(json_decode($r->getContent(), true) ?? []);

        return response()->json(['recibido' => true]);
    }
}
