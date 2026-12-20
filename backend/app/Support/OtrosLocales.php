<?php

namespace App\Support;

use App\Models\Salida;
use App\Models\VentaDetalle;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Lo que se le debe a otros locales por los productos que se consiguieron con ellos para venderlos. */
class OtrosLocales
{
    /** Con qué se le paga: "caja" registra la salida de dinero; "otro" (transferencia, dinero aparte) solo lo anota. */
    public const FORMAS = ['caja', 'otro'];

    /**
     * Deja liquidados esos renglones. Todos tienen que ser del mismo local.
     *
     * @param  int[]  $ids
     * @return array{local: string, monto: float}  monto negativo: el local regresó el dinero de piezas devueltas
     */
    public static function liquidar(array $ids, string $forma): array
    {
        return DB::transaction(function () use ($ids, $forma) {
            /** @var Collection<int, VentaDetalle> $detalles */
            $detalles = VentaDetalle::deOtroLocal()->with('venta')->whereIn('id', $ids)->lockForUpdate()->get()
                ->filter(fn ($d) => $d->debe_local != 0);
            if ($detalles->isEmpty()) {
                throw new RuntimeException('Esos productos ya están pagados.');
            }
            if ($detalles->pluck('local_origen')->unique()->count() > 1) {
                throw new RuntimeException('Paga a un local a la vez.');
            }
            $local = $detalles->first()->local_origen;
            $monto = round($detalles->sum(fn ($d) => $d->debe_local), 2);
            if ($forma === 'caja' && $monto < 0) {
                throw new RuntimeException("{$local} te debe " . dinero(-$monto) . ' por piezas devueltas: márcalo como regresado.');
            }
            $salida = null;
            if ($forma === 'caja' && $monto > 0) {
                $piezas = $detalles->map(fn ($d) => "{$d->nombre} (venta {$d->venta->folio})")->implode(', ');
                $salida = Salida::create([
                    'fecha' => now(), 'concepto' => "Pago a {$local}", 'categoria' => Salida::OTROS_LOCALES,
                    'monto' => $monto, 'notas' => mb_strimwidth($piezas, 0, 250, '…'), 'user_id' => auth()->id(),
                ]);
            }
            foreach ($detalles as $d) {
                $d->update([
                    'pagado_local' => round($d->vendidas * (float) $d->costo, 2), 'pagado_local_at' => now(),
                    'salida_id' => $salida?->id ?? $d->salida_id,
                ]);
            }

            return ['local' => $local, 'monto' => $monto];
        });
    }

    /** Corrige un pago marcado por error. Si salió de la caja, se quita eliminando esa salida de dinero. */
    public static function deshacer(VentaDetalle $d): void
    {
        if ($d->salida_id) {
            throw new RuntimeException('Se pagó con dinero de la caja: elimina esa salida en Salidas de dinero y volverá a quedar pendiente.');
        }
        $d->update(['pagado_local' => 0, 'pagado_local_at' => null]);
    }
}
