<?php

namespace App\Http\Controllers;

use App\Models\SuscripcionPago;
use App\Models\Taller;
use App\Models\User;
use App\Support\Stripe;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class SuscripcionController extends Controller
{
    public function show(Request $r)
    {
        $taller = $r->user()->taller;
        $mensaje = 'Hola, quiero activar mi plan de '.config('venta.producto')." para el taller \"{$taller->nombre}\" (cuenta #{$taller->id}).";

        return response()->json([
            'taller' => ['id' => $taller->id, 'nombre' => $taller->nombre],
            'vigente' => $taller->vigente(),
            'estado_texto' => $taller->estadoTexto(),
            'dias_restantes' => $taller->diasRestantes(),
            'precio_mensual' => config('venta.precio_mensual'),
            'precio_anual' => config('venta.precio_anual'),
            'precio_mensual_usd' => config('venta.precio_mensual_usd'),
            'precio_anual_usd' => config('venta.precio_anual_usd'),
            'moneda' => config('venta.moneda'),
            'datos_pago' => config('venta.datos_pago'),
            'contacto' => config('venta.whatsapp')
                ? 'https://wa.me/'.preg_replace('/\D/', '', config('venta.whatsapp')).'?text='.rawurlencode($mensaje)
                : null,
            'en_linea' => $this->pagoEnLinea($r->user(), $taller),
            'pagos' => $r->user()->hasRole(User::ROL_ADMIN)
                ? SuscripcionPago::where('taller_id', $taller->id)->latest('id')->limit(12)
                    ->get(['id', 'plan', 'importe', 'moneda', 'automatico', 'hasta', 'recibo_url', 'created_at'])
                : [],
        ]);
    }

    /** null = no hay pago en línea para este usuario (sin configurar, no es administrador, o su cuenta no paga). */
    private function pagoEnLinea(User $u, Taller $t): ?array
    {
        $puedePagar = Stripe::disponiblePara($t) && ! in_array($t->estado, [Taller::CORTESIA, Taller::SUSPENDIDO], true);
        // con un cobro automático vivo siempre se muestra, para que lo pueda cancelar
        if (! $u->hasRole(User::ROL_ADMIN) || ! Stripe::configurado() || (! $puedePagar && ! $t->stripe_suscripcion)) {
            return null;
        }

        return [
            'puede_pagar' => $puedePagar && ! $t->stripe_suscripcion,
            'prueba' => Stripe::dePrueba(),
            'automatico' => (bool) $t->stripe_suscripcion,
            'cobro_fallido' => in_array($t->stripe_estado, ['past_due', 'unpaid'], true),
            'cancela' => (bool) $t->stripe_cancela,
        ];
    }

    /** Abre la página de pago de Stripe. */
    public function pagar(Request $r)
    {
        $d = $r->validate([
            'plan' => ['required', 'in:mensual,anual'],
            'automatico' => ['required', 'boolean'],
            'moneda' => ['required', Rule::in(['MXN', 'USD'])],
        ]);
        $t = $r->user()->taller;
        $enLinea = $this->pagoEnLinea($r->user(), $t);
        abort_if($enLinea['automatico'] ?? false, 422, 'Ya tienes el cobro automático activo. Adminístralo desde tu suscripción.');
        abort_unless($enLinea['puede_pagar'] ?? false, 403, 'El pago en línea no está disponible para esta cuenta.');
        abort_if(! $d['automatico'] && $d['plan'] === 'mensual', 422, 'El plan mensual se paga con cobro automático.');
        abort_if($d['moneda'] === 'USD' && ! config("venta.precio_{$d['plan']}_usd"), 422, 'Este plan no se cobra en dólares.');

        return $this->abrir(fn () => Stripe::urlDePago($t, $r->user(), $d['plan'], $d['automatico'], $d['moneda']));
    }

    /** Página de Stripe para cambiar la tarjeta, ver recibos o cancelar el cobro automático. */
    public function portal(Request $r)
    {
        $t = $r->user()->taller;
        // aunque esté suspendido o en cortesía: siempre debe poder cancelar un cobro que sigue activo
        abort_unless($r->user()->hasRole(User::ROL_ADMIN) && Stripe::configurado() && $t->stripe_cliente, 403, 'Esta cuenta no tiene pagos en línea.');

        return $this->abrir(fn () => Stripe::urlDelPortal($t));
    }

    private function abrir(\Closure $url)
    {
        try {
            return response()->json(['url' => $url()]);
        } catch (RequestException|ConnectionException $e) {
            Log::error('Stripe: '.($e instanceof RequestException ? $e->response->json('error.message') : $e->getMessage()));

            return response()->json(['message' => 'No se pudo abrir la página de pago. Intenta de nuevo o escríbenos por WhatsApp.'], 502);
        }
    }
}
