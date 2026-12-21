<?php

namespace App\Support;

use App\Models\SuscripcionPago;
use App\Models\Taller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cobro de la suscripción de los talleres con Stripe. La tarjeta se captura en la página de Stripe:
 * aquí nunca pasan ni se guardan datos de tarjetas. El plan se activa solo cuando Stripe avisa del pago (webhook).
 * Cómo se configura: deploy/STRIPE.md
 */
class Stripe
{
    private const API = 'https://api.stripe.com/v1/';
    private const VERSION = '2025-03-31.basil';
    /** Días extra tras el fin del periodo, por si el cobro automático tarda o la tarjeta falla la primera vez. */
    private const GRACIA = 3;

    public static function configurado(): bool
    {
        return config('services.stripe.secret') && config('services.stripe.webhook_secret');
    }

    public static function dePrueba(): bool
    {
        return (bool) preg_match('/^(sk|rk)_test_/', (string) config('services.stripe.secret'));
    }

    /** En producción, unas claves de prueba solo sirven para el taller indicado: si no, cualquiera activaría su plan con una tarjeta falsa. */
    public static function disponiblePara(Taller $t): bool
    {
        return self::configurado()
            && (! self::dePrueba() || ! app()->isProduction() || $t->id === (int) config('services.stripe.taller_prueba'));
    }

    /** Página de pago de Stripe. $automatico: tarjeta que se cobra sola cada periodo; si no, un solo pago. */
    public static function urlDePago(Taller $t, User $u, string $plan, bool $automatico, string $moneda): string
    {
        $importe = (float) config('venta.precio_'.$plan.($moneda === 'USD' ? '_usd' : ''));
        $precio = [
            'currency' => strtolower($moneda),
            'unit_amount' => (int) round($importe * 100),
            'product_data' => ['name' => config('venta.producto').' plan '.$plan],
        ];
        $meta = ['taller_id' => $t->id, 'plan' => $plan];
        $regreso = rtrim(config('app.frontend_url'), '/').'/ajustes/suscripcion?pago=';
        $datos = [
            'mode' => $automatico ? 'subscription' : 'payment',
            'locale' => 'es',
            'client_reference_id' => $t->id,
            'success_url' => $regreso.'enviado',
            'cancel_url' => $regreso.'cancelado',
            'metadata' => $meta,
        ];
        if ($automatico) {
            $precio['recurring'] = ['interval' => $plan === 'anual' ? 'year' : 'month'];
            $datos += ['payment_method_types' => ['card'], 'subscription_data' => ['metadata' => $meta]];
        } else {
            $datos['payment_intent_data'] = ['metadata' => $meta];
            $datos['payment_method_types'] = ['card'];
            // OXXO y transferencia solo existen en pesos
            if ($moneda === 'MXN') {
                $datos['payment_method_types'] = ['card', 'oxxo', 'customer_balance'];
                $datos['payment_method_options'] = [
                    'oxxo' => ['expires_after_days' => 3],
                    'customer_balance' => ['funding_type' => 'bank_transfer', 'bank_transfer' => ['type' => 'mx_bank_transfer']],
                ];
            }
        }
        $datos['line_items'] = [['quantity' => 1, 'price_data' => $precio]];

        try {
            return self::pedir('checkout/sessions', $datos + ['customer' => self::cliente($t, $u)])['url'];
        } catch (RequestException $e) {
            // el cliente guardado ya no existe (se borró, o era del modo de prueba): se crea otro
            if ($e->response->json('error.param') !== 'customer') {
                throw $e;
            }
            $t->forceFill(['stripe_cliente' => null])->save();

            return self::pedir('checkout/sessions', $datos + ['customer' => self::cliente($t, $u)])['url'];
        }
    }

    /** Página de Stripe donde el taller cambia su tarjeta, ve sus recibos o cancela el cobro automático. */
    public static function urlDelPortal(Taller $t): string
    {
        return self::pedir('billing_portal/sessions', [
            'customer' => $t->stripe_cliente,
            'locale' => 'es',
            'return_url' => rtrim(config('app.frontend_url'), '/').'/ajustes/suscripcion',
        ])['url'];
    }

    private static function cliente(Taller $t, User $u): string
    {
        if (! $t->stripe_cliente) {
            $c = self::pedir('customers', ['name' => $t->nombre, 'email' => $u->email, 'metadata' => ['taller_id' => $t->id]]);
            $t->forceFill(['stripe_cliente' => $c['id']])->save();
        }

        return $t->stripe_cliente;
    }

    private static function pedir(string $ruta, array $datos): array
    {
        return Http::withToken(config('services.stripe.secret'))
            ->withHeaders(['Stripe-Version' => self::VERSION])
            ->asForm()->connectTimeout(5)->timeout(20)
            ->post(self::API.$ruta, $datos)->throw()->json();
    }

    /** ¿El aviso viene de Stripe? Revisa la firma HMAC y que no sea viejo (5 minutos). */
    public static function firmaValida(string $cuerpo, string $firma): bool
    {
        $secreto = (string) config('services.stripe.webhook_secret');
        if ($secreto === '' || ! preg_match('/(?:^|,)t=(\d+)/', $firma, $t) || abs(time() - (int) $t[1]) > 300) {
            return false;
        }
        $esperada = hash_hmac('sha256', $t[1].'.'.$cuerpo, $secreto);
        preg_match_all('/(?:^|,)v1=([a-f0-9]+)/', $firma, $v1);

        return (bool) array_filter($v1[1], fn ($f) => hash_equals($esperada, $f));
    }

    /** Aplica un aviso de Stripe. Puede llegar repetido o en desorden: cada pago se abona una sola vez. */
    public static function procesar(array $evento): void
    {
        // un pago de prueba nunca activa nada si las claves son las reales (ni al revés)
        if (($evento['livemode'] ?? false) === self::dePrueba()) {
            return;
        }
        $o = $evento['data']['object'] ?? [];
        match ($evento['type'] ?? '') {
            'checkout.session.completed', 'checkout.session.async_payment_succeeded' => self::sesionPagada($o),
            'invoice.paid' => self::facturaPagada($o),
            'customer.subscription.updated', 'customer.subscription.deleted' => self::suscripcionCambio($o),
            default => null,
        };
    }

    /** Pago único. Con OXXO o transferencia la sesión se completa sin pagar, y el aviso del dinero llega después. */
    private static function sesionPagada(array $s): void
    {
        if (($s['mode'] ?? '') !== 'payment' || ($s['payment_status'] ?? '') !== 'paid') {
            return; // la suscripción se abona con su factura (invoice.paid)
        }
        $plan = $s['metadata']['plan'] ?? null;
        if (! in_array($plan, ['mensual', 'anual'], true)) {
            return; // no es un cobro de RepaPOS
        }
        self::abonar($s, $s['id'], $plan, $s['amount_total'], $s['currency']);
    }

    private static function facturaPagada(array $f): void
    {
        // la suscripción viene en un lugar u otro según la versión de la API con la que se creó el webhook
        $suscripcion = $f['parent']['subscription_details']['subscription'] ?? $f['subscription'] ?? null;
        $periodo = $f['lines']['data'][0]['period'] ?? null;
        if (! $suscripcion || ! $periodo || ($f['amount_paid'] ?? 0) <= 0) {
            return;
        }
        $fin = Carbon::createFromTimestamp($periodo['end'], config('app.timezone'))->startOfDay();
        $plan = $periodo['end'] - $periodo['start'] > 200 * 86400 ? 'anual' : 'mensual';
        self::abonar($f, $f['id'], $plan, $f['amount_paid'], $f['currency'], $suscripcion, $fin->addDays(self::GRACIA));
    }

    private static function abonar(array $o, string $ref, string $plan, int $centavos, string $moneda, ?string $suscripcion = null, ?Carbon $minimo = null): void
    {
        DB::transaction(function () use ($o, $ref, $plan, $centavos, $moneda, $suscripcion, $minimo) {
            $t = self::taller($o);
            if (! $t || SuscripcionPago::where('stripe_ref', $ref)->exists()) {
                return;
            }
            // se suma a lo que le queda pagado o de prueba, para que no pierda días por pagar antes
            $vence = $t->pagado_hasta?->gte(today()) ? $t->pagado_hasta : ($t->estado === Taller::PRUEBA ? $t->prueba_hasta : null);
            $base = $vence?->gte(today()) ? $vence->copy() : today();
            $hasta = $plan === 'anual' ? $base->addYearNoOverflow() : $base->addMonthNoOverflow();
            if ($minimo?->gt($hasta)) {
                $hasta = $minimo;
            }

            SuscripcionPago::create([
                'taller_id' => $t->id, 'plan' => $plan, 'importe' => $centavos / 100, 'moneda' => strtoupper($moneda),
                'automatico' => (bool) $suscripcion, 'hasta' => $hasta, 'stripe_ref' => $ref, 'recibo_url' => $o['hosted_invoice_url'] ?? null,
            ]);
            $t->pagado_hasta = $hasta;
            // suspender y dar cortesía son decisiones del dueño del sistema: un pago no las cambia
            if (! in_array($t->estado, [Taller::SUSPENDIDO, Taller::CORTESIA], true)) {
                $t->estado = Taller::ACTIVO;
            }
            if ($suscripcion) {
                if ($t->stripe_suscripcion !== $suscripcion) {
                    $t->stripe_cancela = false;
                }
                $t->stripe_suscripcion = $suscripcion;
                $t->stripe_estado = 'active';
            }
            $t->save();
        });
    }

    private static function suscripcionCambio(array $s): void
    {
        DB::transaction(function () use ($s) {
            $t = self::taller($s);
            if (! $t || $t->stripe_suscripcion !== $s['id']) {
                return;
            }
            $terminada = in_array($s['status'], ['canceled', 'incomplete_expired'], true);
            $t->forceFill([
                'stripe_suscripcion' => $terminada ? null : $s['id'],
                'stripe_estado' => $terminada ? null : $s['status'],
                'stripe_cancela' => ! $terminada && (($s['cancel_at_period_end'] ?? false) || ($s['cancel_at'] ?? null)),
            ])->save();
        });
    }

    /** Taller al que pertenece el aviso (bloqueado mientras se actualiza). */
    private static function taller(array $o): ?Taller
    {
        $t = isset($o['customer']) ? Taller::where('stripe_cliente', $o['customer'])->lockForUpdate()->first() : null;
        if (! $t) {
            Log::warning('Stripe: aviso de un cliente que no es de ningún taller', ['objeto' => $o['id'] ?? null]);
        }

        return $t;
    }
}
