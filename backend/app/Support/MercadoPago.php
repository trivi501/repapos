<?php

namespace App\Support;

use App\Models\SuscripcionPago;
use App\Models\Taller;
use Carbon\Carbon;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Cobro de la suscripción de los talleres con Mercado Pago (pesos). La tarjeta se captura en la página de Mercado Pago.
 * Los avisos solo dicen "cambió el pago X": aquí siempre se consulta X con nuestra clave, así que un aviso falso no activa nada.
 * Cómo se configura: deploy/MERCADO-PAGO.md
 */
class MercadoPago
{
    private const API = 'https://api.mercadopago.com/';
    /** Días extra tras el periodo, mientras Mercado Pago reintenta si la tarjeta falla. */
    private const GRACIA = 3;

    public static function configurado(): bool
    {
        return (bool) config('services.mercadopago.token');
    }

    /** Con un taller de prueba indicado, solo él ve los botones (las tarjetas de prueba activarían el plan de cualquiera). */
    public static function dePrueba(): bool
    {
        return (bool) config('services.mercadopago.taller_prueba') || str_starts_with((string) config('services.mercadopago.token'), 'TEST-');
    }

    public static function disponiblePara(Taller $t): bool
    {
        return self::configurado()
            && (! self::dePrueba() || ! app()->isProduction() || $t->id === (int) config('services.mercadopago.taller_prueba'));
    }

    /** Cobro automático con tarjeta. $correo debe ser el de la cuenta de Mercado Pago de quien paga. */
    public static function urlDeSuscripcion(Taller $t, string $plan, string $correo): string
    {
        // el intento anterior que quedó a medias se cancela: si no, podría autorizar los dos y pagar doble
        if ($t->mp_pendiente) {
            try {
                self::pedir('put', 'preapproval/'.$t->mp_pendiente, ['status' => 'cancelled']);
            } catch (RequestException $e) {
                if ($e->response->serverError()) {
                    throw $e;
                }
            }
        }
        $s = self::pedir('post', 'preapproval', [
            'reason' => config('venta.producto').' plan '.$plan,
            'external_reference' => self::referencia($t, $plan),
            'payer_email' => $correo,
            'back_url' => self::regreso('enviado'),
            'status' => 'pending',
            'auto_recurring' => [
                'frequency' => $plan === 'anual' ? 12 : 1,
                'frequency_type' => 'months',
                'transaction_amount' => (float) config('venta.precio_'.$plan),
                'currency_id' => 'MXN',
            ],
        ]);
        $t->forceFill(['mp_pendiente' => $s['id']])->save();

        return $s['init_point'];
    }

    /** Un año en un solo pago: tarjeta, OXXO, transferencia o saldo de Mercado Pago. */
    public static function urlDePagoUnico(Taller $t): string
    {
        $datos = [
            'items' => [['title' => config('venta.producto').' plan anual', 'quantity' => 1, 'unit_price' => (float) config('venta.precio_anual'), 'currency_id' => 'MXN']],
            'external_reference' => self::referencia($t, 'unico'),
            'back_urls' => ['success' => self::regreso('enviado'), 'pending' => self::regreso('enviado'), 'failure' => self::regreso('cancelado')],
            'payment_methods' => ['installments' => 1],
            'statement_descriptor' => 'REPAPOS',
        ];
        // Mercado Pago solo acepta direcciones públicas con https (en una PC local no se mandan)
        $avisos = route('mercadopago.aviso');
        if (str_starts_with($avisos, 'https://')) {
            $datos += ['notification_url' => $avisos.'?source_news=webhooks', 'auto_return' => 'approved'];
        }

        return self::pedir('post', 'checkout/preferences', $datos)['init_point'];
    }

    /** Página de Mercado Pago donde se cambia la tarjeta del cobro automático. */
    public static function urlDeTarjeta(Taller $t): string
    {
        return self::pedir('get', 'preapproval/'.$t->mp_suscripcion)['init_point'];
    }

    /** Ya no se le vuelve a cobrar; conserva lo que ya pagó. */
    public static function cancelar(Taller $t): void
    {
        try {
            self::pedir('put', 'preapproval/'.$t->mp_suscripcion, ['status' => 'cancelled']);
        } catch (RequestException $e) {
            // solo se da por cancelada si de verdad lo está (por ejemplo, la canceló desde Mercado Pago)
            if ((self::pedir('get', 'preapproval/'.$t->mp_suscripcion)['status'] ?? '') !== 'cancelled') {
                throw $e;
            }
        }
        $t->forceFill(['mp_suscripcion' => null, 'mp_fallido' => false])->save();
    }

    /** Aviso de Mercado Pago: consulta lo que cambió y lo aplica. Puede llegar repetido o en desorden. */
    public static function aviso(string $tipo, string $id): void
    {
        [$ruta, $aplicar] = match ($tipo) {
            'payment' => ['v1/payments/', self::pagoUnico(...)],
            'subscription_preapproval' => ['preapproval/', self::suscripcion(...)],
            'subscription_authorized_payment' => ['authorized_payments/', self::cobro(...)],
            default => [null, null],
        };
        if (! $ruta || ! preg_match('/^[A-Za-z0-9]{1,64}$/', $id)) {
            return;
        }
        try {
            $aplicar(self::pedir('get', $ruta.$id));
        } catch (RequestException $e) {
            // no existe (por ejemplo, el aviso simulado de su panel): no tiene caso que lo reintente
            if ($e->response->status() !== 404) {
                throw $e;
            }
        }
    }

    /** Pregunta por los pagos de un taller sin esperar el aviso: al volver de pagar, o si está por vencer. */
    public static function revisar(Taller $t): void
    {
        if ($id = $t->mp_pendiente ?? $t->mp_suscripcion) {
            self::suscripcion(self::pedir('get', 'preapproval/'.$id));
            foreach (self::pedir('get', 'authorized_payments/search', ['preapproval_id' => $id])['results'] ?? [] as $c) {
                self::cobro($c);
            }
        }
        $pagos = self::pedir('get', 'v1/payments/search', ['external_reference' => self::referencia($t, 'unico'), 'status' => 'approved']);
        foreach ($pagos['results'] ?? [] as $p) {
            self::pagoUnico($p);
        }
    }

    private static function pagoUnico(array $p): void
    {
        [$id, $plan] = self::leerReferencia($p['external_reference'] ?? null);
        if ($plan !== 'unico' || ($p['status'] ?? '') !== 'approved' || ($p['currency_id'] ?? '') !== 'MXN') {
            return; // los cobros automáticos se abonan en cobro()
        }
        DB::transaction(function () use ($id, $p) {
            if ($t = Taller::lockForUpdate()->find($id)) {
                SuscripcionPago::abonar($t, 'mp-'.$p['id'], 'anual', (float) $p['transaction_amount'], 'MXN', false);
            }
        });
    }

    private static function suscripcion(array $s): void
    {
        DB::transaction(function () use ($s) {
            $t = self::tallerDe($s['id'], $s['external_reference'] ?? null);
            if (! $t) {
                return;
            }
            if ($s['status'] === 'cancelled') {
                $t->mp_suscripcion = $t->mp_suscripcion === $s['id'] ? null : $t->mp_suscripcion;
                $t->mp_pendiente = $t->mp_pendiente === $s['id'] ? null : $t->mp_pendiente;
                $t->mp_fallido = $t->mp_suscripcion && $t->mp_fallido;
            } elseif ($s['status'] !== 'pending') {
                $nueva = $t->mp_suscripcion !== $s['id'];
                $t->mp_suscripcion = $s['id'];
                $t->mp_pendiente = null;
                // pausada = se agotaron los reintentos
                $t->mp_fallido = $s['status'] === 'paused' || (! $nueva && $t->mp_fallido);
                // el primer cobro puede tardar: ya autorizó su tarjeta, así que entra desde ahora (a lo más una vez por semana)
                if ($nueva && $s['status'] === 'authorized' && ! $t->vigente() && $t->estado !== Taller::SUSPENDIDO
                    && Cache::add('mp-acceso-'.$t->id, true, now()->addWeek())) {
                    $t->fill(['estado' => Taller::ACTIVO, 'pagado_hasta' => today()->addDay()]);
                }
            }
            $t->save();
        });
    }

    /** Un cobro del periodo, aprobado o rechazado. */
    private static function cobro(array $c): void
    {
        DB::transaction(function () use ($c) {
            [, $plan] = self::leerReferencia($c['external_reference'] ?? null);
            $t = self::tallerDe($c['preapproval_id'] ?? '', $c['external_reference'] ?? null);
            if (! $t || ! in_array($plan, ['mensual', 'anual'], true)) {
                return;
            }
            $estado = $c['payment']['status'] ?? null;
            if ($estado === 'approved') {
                $desde = Carbon::parse($c['debit_date'] ?? now())->timezone(config('app.timezone'))->startOfDay();
                $minimo = ($plan === 'anual' ? $desde->addYearNoOverflow() : $desde->addMonthNoOverflow())->addDays(self::GRACIA);
                $abonado = SuscripcionPago::abonar($t, 'mp-'.$c['payment']['id'], $plan, (float) $c['transaction_amount'], $c['currency_id'] ?? 'MXN', true, $minimo);
                if ($abonado) {
                    $t->forceFill(['mp_fallido' => false])->save();
                }
            } elseif ($estado === 'rejected' && $t->mp_suscripcion === $c['preapproval_id']
                && Carbon::parse($c['debit_date'] ?? now())->gt(now()->subDays(20))) {
                $t->forceFill(['mp_fallido' => true])->save();
            }
        });
    }

    /** Taller de esa suscripción (bloqueado mientras se actualiza). Si ya tiene otra activa, la ajena se ignora salvo para abonar. */
    private static function tallerDe(string $suscripcion, ?string $referencia): ?Taller
    {
        if ($suscripcion === '') {
            return null;
        }
        $t = Taller::where('mp_suscripcion', $suscripcion)->orWhere('mp_pendiente', $suscripcion)->lockForUpdate()->first();
        [$id, $plan] = self::leerReferencia($referencia);

        return $t ?? ($plan ? Taller::whereNull('mp_suscripcion')->lockForUpdate()->find($id) : null);
    }

    private static function referencia(Taller $t, string $plan): string
    {
        return "repapos-{$t->id}-{$plan}";
    }

    /** "repapos-18-mensual" => [18, 'mensual'] */
    private static function leerReferencia(?string $r): array
    {
        return preg_match('/^repapos-(\d+)-(mensual|anual|unico)$/', (string) $r, $m) ? [(int) $m[1], $m[2]] : [null, null];
    }

    private static function regreso(string $como): string
    {
        return rtrim(config('app.frontend_url'), '/').'/ajustes/suscripcion?pago='.$como;
    }

    private static function pedir(string $metodo, string $ruta, array $datos = []): array
    {
        return Http::withToken(config('services.mercadopago.token'))->acceptJson()->connectTimeout(5)->timeout(15)
            ->{$metodo}(self::API.$ruta, $datos)->throw()->json() ?? [];
    }
}
