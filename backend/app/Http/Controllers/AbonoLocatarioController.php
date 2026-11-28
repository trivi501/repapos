<?php

namespace App\Http\Controllers;

use App\Models\Credito;
use App\Models\Locatario;
use App\Models\Pago;
use App\Models\Telefono;
use App\Models\Venta;
use App\Support\WhatsApp;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * "Abonar a locatario": el locatario deja un monto y se va descontando de sus trabajos ya hechos
 * (Listos o entregados que deben): primero lo entregado, del más antiguo al más nuevo.
 * Cada parte entra a la caja como cobro de ese teléfono, con la forma de pago y la nota.
 * Lo que sobre queda como saldo a favor. Al final se da la nota de cómo se aplicó.
 */
class AbonoLocatarioController extends Controller
{
    /** Vista previa: cómo se repartiría el monto (sin guardar nada). */
    public function plan(Request $r, Locatario $locatario)
    {
        $r->validate(['monto' => ['nullable', 'numeric', 'min:0']]);
        $monto = (float) $r->input('monto', 0);
        $hechos = $this->hechos($locatario);
        [$plan, $sobrante] = $this->repartir($hechos, $monto);

        return response()->json([
            'locatario' => ['id' => $locatario->id, 'nombre' => $locatario->nombre],
            'debe_hechos' => round((float) $hechos->sum('saldo'), 2),
            'trabajos' => $hechos->count(),
            'en_taller' => round((float) $locatario->telefonos()->conSaldo()->where('resultado', Telefono::EN_TALLER)->where('entregado', false)
                ->selectRaw('SUM(total - pagado) as s')->value('s'), 2),
            'plan' => $plan->map(fn ($p) => $this->fila($p))->values(),
            'sobrante' => $sobrante,
        ]);
    }

    public function abonar(Request $r, Locatario $locatario)
    {
        $d = $r->validate([
            'monto' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'metodo' => ['required', Rule::in(Venta::METODOS)],
            'nota' => ['nullable', 'string', 'max:150'],
        ], [
            'monto.required' => 'Escribe cuánto abona.',
            'monto.gt' => 'El abono debe ser mayor a cero.',
            'metodo.required' => 'Elige cómo pagó.',
        ]);
        $monto = round((float) $d['monto'], 2);
        $nota = trim((string) ($d['nota'] ?? ''));
        $concepto = mb_substr('Abono a cuenta'.($nota !== '' ? ': '.$nota : ''), 0, 255);

        [$plan, $sobrante] = DB::transaction(function () use ($locatario, $monto, $d, $nota, $concepto) {
            [$plan, $sobrante] = $this->repartir($this->hechos($locatario, true), $monto);
            foreach ($plan as $p) {
                $t = $p['telefono'];
                $t->cambiarPagado(round((float) $t->pagado + $p['monto'], 2), $concepto, $d['metodo']);
            }
            // lo que sobra: saldo a favor (entra a la caja igual, con la misma forma de pago)
            if ($sobrante > 0) {
                $pago = Pago::create([
                    'fecha' => now(), 'telefono_id' => null, 'locatario_id' => $locatario->id,
                    'descripcion' => $locatario->nombre.' - (saldo a favor)', 'concepto' => mb_substr('Sobrante de abono a cuenta'.($nota !== '' ? ': '.$nota : ''), 0, 255),
                    'monto' => $sobrante, 'metodo' => $d['metodo'], 'user_id' => auth()->id(),
                ]);
                Credito::create([
                    'fecha' => now(), 'locatario_id' => $locatario->id, 'tipo' => Credito::DEPOSITO,
                    'concepto' => 'Sobrante de abono a cuenta', 'monto' => $sobrante, 'pago_id' => $pago->id, 'user_id' => auth()->id(),
                ]);
            }

            return [$plan, $sobrante];
        });

        $locatario->refresh();
        $nota_pago = [
            'fecha' => now()->toDateTimeString(),
            'locatario' => $locatario->nombre,
            'monto' => $monto,
            'metodo' => $d['metodo'],
            'nota' => $nota,
            'plan' => $plan->map(fn ($p) => $this->fila($p) + ['queda' => round($p['debe'] - $p['monto'], 2)])->values(),
            'sobrante' => $sobrante,
            'a_favor' => $locatario->saldoAFavor(),
            'debe' => $locatario->deuda(),
            'atendio' => $r->user()->name,
        ];
        $nota_pago['whatsapp'] = WhatsApp::link($locatario->whatsapp, $this->textoNota($nota_pago, $r->user()->taller?->nombre ?? ''));
        $nota_pago['tiene_whatsapp'] = (bool) $locatario->whatsapp;

        $liquidados = $plan->where('parcial', false)->count();
        $mensaje = 'Abono de '.dinero($monto).' ('.mb_strtolower($d['metodo']).') a '.$locatario->nombre.': '
            .($plan->isEmpty() ? 'no tenía trabajos hechos que deber' : ($liquidados.' '.($liquidados === 1 ? 'trabajo liquidado' : 'trabajos liquidados')
                .($plan->contains('parcial', true) ? ' y un abono parcial' : '')))
            .($sobrante > 0 ? '; sobraron '.dinero($sobrante).' a su saldo a favor' : '').'.';

        return response()->json(['message' => $mensaje, 'nota_pago' => $nota_pago], 201);
    }

    /** Trabajos hechos que deben: entregados primero, luego los Listos; cada grupo del más antiguo al más nuevo. */
    protected function hechos(Locatario $l, bool $bloquear = false): Collection
    {
        $q = $l->telefonos()->conSaldo()
            ->where(fn ($w) => $w->where('entregado', true)->orWhere('resultado', Telefono::LISTO))
            ->orderByDesc('entregado')->orderBy('fecha_recibido')->orderBy('id');
        if ($bloquear) {
            $q->lockForUpdate();
        }

        return $q->with('locatario')->get()->filter(fn (Telefono $t) => $t->saldo > 0)->values();
    }

    /** Liquida los que alcance y al último le abona lo que quede. Devuelve [plan, sobrante]. */
    protected function repartir(Collection $hechos, float $monto): array
    {
        $disponible = round($monto, 2);
        $plan = collect();
        foreach ($hechos as $t) {
            if ($disponible <= 0) {
                break;
            }
            $usar = round(min($disponible, $t->saldo), 2);
            $plan->push(['telefono' => $t, 'debe' => $t->saldo, 'monto' => $usar, 'parcial' => $usar < $t->saldo]);
            $disponible = round($disponible - $usar, 2);
        }

        return [$plan, max(0, $disponible)];
    }

    protected function fila(array $p): array
    {
        $t = $p['telefono'];

        return [
            'id' => $t->id, 'modelo' => $t->modelo, 'trabajo' => $t->trabajo, 'entregado' => (bool) $t->entregado,
            'fecha_recibido' => $t->fecha_recibido?->toDateString(), 'debe' => $p['debe'], 'monto' => $p['monto'], 'parcial' => $p['parcial'],
        ];
    }

    protected function textoNota(array $n, string $taller): string
    {
        $lineas = ["*{$taller}*", 'Nota de abono · '.now()->format('d/m/Y H:i'), "Locatario: {$n['locatario']}",
            'Abono: *'.dinero($n['monto']).'* ('.mb_strtolower($n['metodo']).')'];
        if ($n['nota'] !== '') {
            $lineas[] = 'Nota: '.$n['nota'];
        }
        $lineas[] = '';
        $lineas[] = 'Se aplicó a:';
        foreach ($n['plan'] as $p) {
            $lineas[] = "#{$p['id']} {$p['modelo']}".($p['trabajo'] ? " ({$p['trabajo']})" : '').': '.dinero($p['monto'])
                .($p['queda'] > 0 ? ' · queda '.dinero($p['queda']) : ' · liquidado');
        }
        if ($n['sobrante'] > 0) {
            $lineas[] = 'A tu saldo a favor: '.dinero($n['sobrante']);
        }
        $lineas[] = '';
        $lineas[] = 'Debes en total: *'.dinero($n['debe']).'*';
        if ($n['a_favor'] > 0) {
            $lineas[] = 'Saldo a favor: '.dinero($n['a_favor']);
        }
        $lineas[] = '¡Gracias!';

        return implode("\n", $lineas);
    }
}
