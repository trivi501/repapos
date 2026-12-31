<?php

namespace App\Http\Controllers;

use App\Models\SuscripcionPago;
use App\Models\Taller;
use App\Models\User;
use App\Support\MercadoPago;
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
        // al volver de pagar no se espera el aviso; y si está por vencer se revisa por si algún aviso se perdió
        if (MercadoPago::configurado() && $r->user()->hasRole(User::ROL_ADMIN)
            && ($r->boolean('revisar') || ($taller->mp_suscripcion && $taller->diasRestantes() <= 3))) {
            try {
                MercadoPago::revisar($taller);
                $taller->refresh();
            } catch (RequestException|ConnectionException $e) {
                $this->registrar($e);
            }
        }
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
            'referidos' => $r->user()->hasRole(User::ROL_ADMIN) ? $this->referidos($taller) : null,
        ]);
    }

    /** Su enlace para recomendar RepaPOS y lo que lleva ganado por los talleres que recomendó (por moneda). */
    private function referidos(Taller $taller): array
    {
        $comisiones = SuscripcionPago::where('comision_taller_id', $taller->id)
            ->selectRaw('moneda, SUM(comision_importe) AS ganado, SUM(CASE WHEN comision_pagada_at IS NULL THEN comision_importe ELSE 0 END) AS pendiente')
            ->groupBy('moneda')->get();

        return [
            'enlace' => $taller->enlaceReferido(),
            'codigo' => $taller->codigo_referido,
            'porcentaje' => $taller->porcentajeComision(),
            'talleres' => $taller->referidos()->count(),
            'totales' => $comisiones->map(fn ($c) => ['moneda' => $c->moneda, 'ganado' => (float) $c->ganado, 'pendiente' => (float) $c->pendiente])->values(),
        ];
    }

    /** null = no hay pago en línea para este usuario (sin configurar, no es administrador, o su cuenta no paga). */
    private function pagoEnLinea(User $u, Taller $t): ?array
    {
        $automatico = $t->mp_suscripcion || $t->stripe_suscripcion;
        $paga = ! in_array($t->estado, [Taller::CORTESIA, Taller::SUSPENDIDO], true);
        $mp = $paga && MercadoPago::disponiblePara($t);
        $stripe = $paga && Stripe::disponiblePara($t);
        // con un cobro automático vivo siempre se muestra, para que lo pueda cancelar
        if (! $u->hasRole(User::ROL_ADMIN) || (! $mp && ! $stripe && ! $automatico)) {
            return null;
        }

        return [
            'puede_pagar' => ($mp || $stripe) && ! $automatico,
            // con quién se paga en pesos; los dólares siempre van por Stripe
            'mercado_pago' => $t->mp_suscripcion ? true : ($t->stripe_suscripcion ? false : $mp),
            'dolares' => $stripe,
            'prueba' => $mp ? MercadoPago::dePrueba() : ($stripe && Stripe::dePrueba()),
            // en pruebas no se propone el correo del usuario: es real y Mercado Pago lo rechaza
            'correo' => $mp && MercadoPago::dePrueba() ? (string) config('services.mercadopago.correo_prueba') : $u->email,
            'automatico' => (bool) $automatico,
            'cobro_fallido' => $t->mp_suscripcion ? $t->mp_fallido : in_array($t->stripe_estado, ['past_due', 'unpaid'], true),
            'cancela' => ! $t->mp_suscripcion && $t->stripe_cancela,
        ];
    }

    /** Abre la página de pago: Mercado Pago en pesos, Stripe en dólares (o en pesos si no hay Mercado Pago). */
    public function pagar(Request $r)
    {
        $d = $r->validate([
            'plan' => ['required', 'in:mensual,anual'],
            'automatico' => ['required', 'boolean'],
            'moneda' => ['required', Rule::in(['MXN', 'USD'])],
            'correo' => ['nullable', 'email', 'max:255'],
        ]);
        $t = $r->user()->taller;
        $enLinea = $this->pagoEnLinea($r->user(), $t);
        abort_if($enLinea['automatico'] ?? false, 422, 'Ya tienes el cobro automático activo. Adminístralo desde tu suscripción.');
        abort_unless($enLinea['puede_pagar'] ?? false, 403, 'El pago en línea no está disponible para esta cuenta.');
        abort_if(! $d['automatico'] && $d['plan'] === 'mensual', 422, 'El plan mensual se paga con cobro automático.');
        abort_if($d['moneda'] === 'USD' && (! $enLinea['dolares'] || ! config("venta.precio_{$d['plan']}_usd")), 422, 'Este plan no se cobra en dólares.');

        $correo = ($d['correo'] ?? null) ?: $enLinea['correo'];
        $conCorreo = $d['automatico'] && $d['moneda'] === 'MXN' && $enLinea['mercado_pago'];
        abort_if($conCorreo && ! $correo, 422, 'Escribe el correo con el que vas a pagar en Mercado Pago.');
        abort_if($conCorreo && MercadoPago::dePrueba() && strcasecmp($correo, (string) $r->user()->email) === 0, 422,
            'Estás en modo de prueba: escribe el correo de tu cuenta de comprador de prueba de Mercado Pago, no el tuyo.');

        return $this->abrir(fn () => match (true) {
            $d['moneda'] === 'USD' || ! $enLinea['mercado_pago'] => Stripe::urlDePago($t, $r->user(), $d['plan'], $d['automatico'], $d['moneda']),
            $d['automatico'] => MercadoPago::urlDeSuscripcion($t, $d['plan'], $correo),
            default => MercadoPago::urlDePagoUnico($t),
        });
    }

    /** Página para cambiar la tarjeta (con Stripe, también recibos y cancelar). */
    public function portal(Request $r)
    {
        $t = $r->user()->taller;
        // aunque esté suspendido o en cortesía: siempre debe poder cancelar un cobro que sigue activo
        abort_unless($r->user()->hasRole(User::ROL_ADMIN) && ($t->mp_suscripcion || (Stripe::configurado() && $t->stripe_cliente)), 403, 'Esta cuenta no tiene pagos en línea.');

        return $this->abrir(fn () => $t->mp_suscripcion ? MercadoPago::urlDeTarjeta($t) : Stripe::urlDelPortal($t));
    }

    /** Cancela el cobro automático de Mercado Pago (el de Stripe se cancela en su portal). */
    public function cancelar(Request $r)
    {
        $t = $r->user()->taller;
        abort_unless($r->user()->hasRole(User::ROL_ADMIN) && $t->mp_suscripcion, 403, 'Esta cuenta no tiene un cobro automático que cancelar.');

        return $this->intentar(function () use ($t) {
            MercadoPago::cancelar($t);

            return ['message' => 'Cancelaste el cobro automático. Ya no se te cobrará.'];
        }, 'No se pudo cancelar el cobro automático. Intenta de nuevo o escríbenos por WhatsApp.');
    }

    private function abrir(\Closure $url)
    {
        return $this->intentar(fn () => ['url' => $url()], 'No se pudo abrir la página de pago. Intenta de nuevo o escríbenos por WhatsApp.');
    }

    private function intentar(\Closure $accion, string $siFalla)
    {
        try {
            return response()->json($accion());
        } catch (RequestException|ConnectionException $e) {
            $this->registrar($e);
            // en pruebas solo lo ve el taller de prueba, y así se sabe qué corregir
            if (MercadoPago::configurado() && MercadoPago::dePrueba() && $e instanceof RequestException && ($detalle = $e->response->json('message'))) {
                $siFalla .= " (Modo de prueba. Respuesta: {$e->response->status()} {$detalle})";
            }

            return response()->json(['message' => $siFalla], 502);
        }
    }

    private function registrar(\Throwable $e): void
    {
        Log::error('Pago en línea: '.($e instanceof RequestException
            ? $e->response->status().' '.($e->response->json('error.message') ?? $e->response->json('message'))
            : $e->getMessage()));
    }
}
