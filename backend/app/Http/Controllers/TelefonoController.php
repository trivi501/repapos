<?php

namespace App\Http\Controllers;

use App\Models\Credito;
use App\Models\Locatario;
use App\Models\Telefono;
use App\Models\Venta;
use App\Support\SinConexion;
use App\Support\WhatsApp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Teléfonos de locatarios (mayoreo). */
class TelefonoController extends Controller
{
    /** Aplica los filtros de la pantalla (también los usa Exportar). */
    protected function filtrar(Request $r): Builder
    {
        $q = Telefono::query()->with('locatario', 'taller');
        if ($r->filled('locatario')) {
            $q->where('locatario_id', $r->integer('locatario'));
        }
        match ($r->input('estado')) {
            'taller' => $q->where('resultado', Telefono::EN_TALLER)->where('entregado', false),
            'listos' => $q->where('resultado', Telefono::LISTO)->where('entregado', false),
            'noquedo' => $q->where('resultado', Telefono::NO_QUEDO)->where('entregado', false),
            'saldo' => $q->conSaldo(),
            'entregados_deben' => $q->where('entregado', true)->conSaldo(),
            'entregados_pagados' => $q->where('entregado', true)->sinSaldo(),
            default => null,
        };
        if (in_array($r->input('prioridad'), Telefono::PRIORIDADES, true)) {
            $q->where('prioridad', $r->input('prioridad'));
        }
        if ($r->filled('q')) {
            $texto = '%'.$r->input('q').'%';
            $q->where(fn ($w) => $w->where('modelo', 'like', $texto)->orWhere('trabajo', 'like', $texto)
                ->orWhere('notas', 'like', $texto)->orWhere('serie', 'like', $texto)->orWhere('imei', 'like', $texto)
                ->orWhereHas('locatario', fn ($l) => $l->where('nombre', 'like', $texto)));
        }
        // el teléfono conectado por USB: su serie o IMEI (los de antes los tenían en las notas)
        $ident = collect(explode(',', (string) $r->input('ident')))->map(fn ($v) => trim($v))->filter(fn ($v) => strlen($v) >= 5)->values();
        if ($ident->isNotEmpty()) {
            $q->where(function ($w) use ($ident) {
                $w->whereIn('serie', $ident)->orWhereIn('imei', $ident);
                foreach ($ident as $v) {
                    $w->orWhere('notas', 'like', '%'.$v.'%');
                }
            });
        }
        if ($r->boolean('urgentes')) {
            $q->orderByRaw("CASE prioridad WHEN 'ALTA' THEN 1 WHEN 'MEDIA' THEN 2 ELSE 3 END")->orderBy('id');
        } else {
            $q->orderByDesc('id');
        }

        return $q;
    }

    /** El teléfono como lo necesita la tabla: con saldo y enlace para avisar por WhatsApp. */
    private function formato(Telefono $t): array
    {
        $costos = [];
        if (auth()->user()?->can('ordenes.ver_costos')) {
            $t->makeVisible('costo');
            $costos = ['ganancia' => $t->ganancia];
        }

        return $t->toArray() + $costos + ['saldo' => $t->saldo, 'estado_pago' => $t->estado_pago, 'aviso_url' => WhatsApp::aviso($t)];
    }

    public function index(Request $r)
    {
        $q = $this->filtrar($r);

        $noQuedo = Telefono::NO_QUEDO;
        $resumen = (clone $q)->reorder()->toBase()->selectRaw("
            COUNT(*) as telefonos,
            SUM(CASE WHEN entregado = 0 AND resultado = 'EN TALLER' THEN 1 ELSE 0 END) as en_taller,
            SUM(CASE WHEN entregado = 0 AND resultado = 'LISTO' THEN 1 ELSE 0 END) as listos,
            SUM(CASE WHEN entregado = 0 AND resultado = ? THEN 1 ELSE 0 END) as no_quedaron,
            SUM(CASE WHEN resultado <> ? THEN total ELSE 0 END) as total,
            SUM(pagado) as cobrado,
            SUM(CASE WHEN resultado = 'LISTO' AND entregado = 1 AND total > pagado THEN total - pagado ELSE 0 END) as por_cobrar,
            SUM(CASE WHEN resultado = 'LISTO' AND total > pagado THEN total - pagado ELSE 0 END) as deuda_total,
            COALESCE(SUM(costo), 0) as gasto
        ", [$noQuedo, $noQuedo])->first();
        // gasto y ganancia solo para el dueño
        if ($r->user()->can('ordenes.ver_costos')) {
            $resumen->ganancia = round((float) $resumen->total - (float) $resumen->gasto, 2);
        } else {
            unset($resumen->gasto);
        }

        $pagina = $q->paginate($r->integer('por_pagina', 50));
        $pagina->getCollection()->transform(fn (Telefono $t) => $this->formato($t));

        return response()->json($pagina->toArray() + [
            'resumen' => $resumen,
            'locatarios' => Locatario::orderBy('nombre')->get(['id', 'nombre', 'whatsapp']),
            'cuenta' => $r->filled('locatario') ? $this->cuenta($r->integer('locatario')) : null,
            'por_entregar' => $r->filled('locatario') ? $this->porEntregar($r->integer('locatario')) : null,
        ]);
    }

    /** Teléfonos del locatario elegido que ya puede recoger, con lo que pagará, para mandárselos por WhatsApp. */
    private function porEntregar(int $locatarioId): ?array
    {
        $l = Locatario::find($locatarioId);
        $telefonos = $l ? WhatsApp::porEntregar($l) : collect();
        if ($telefonos->isEmpty()) {
            return null;
        }

        return [
            'nombre' => $l->nombre,
            'listos' => $telefonos->where('resultado', Telefono::LISTO)->count(),
            'no_quedaron' => $telefonos->where('resultado', Telefono::NO_QUEDO)->count(),
            'total' => round($telefonos->sum(fn (Telefono $t) => $t->saldo), 2),
            'tiene_whatsapp' => (bool) $l->whatsapp,
            'url' => WhatsApp::link($l->whatsapp, WhatsApp::listaPorEntregar($l, $telefonos)),
        ];
    }

    /**
     * Saldo pendiente del locatario elegido en el filtro, para mandárselo por WhatsApp:
     * sus teléfonos entregados que deben (menos su saldo a favor). Null si no debe nada.
     */
    private function cuenta(int $locatarioId): ?array
    {
        $l = Locatario::find($locatarioId);
        $deben = $l ? WhatsApp::entregadosQueDebe($l) : collect();
        if ($deben->isEmpty()) {
            return null;
        }
        $aFavor = max(0, $l->saldoAFavor());
        $debe = round($deben->sum(fn (Telefono $t) => $t->saldo), 2);

        return [
            'nombre' => $l->nombre,
            'telefonos' => $deben->count(),
            'debe' => $debe,
            'a_pagar' => round(max(0, $debe - $aFavor), 2),
            'tiene_whatsapp' => (bool) $l->whatsapp,
            'url' => WhatsApp::link($l->whatsapp, WhatsApp::cuenta($l, $deben, $aFavor)),
        ];
    }

    /** El teléfono para la copia sin internet de la app: lo mismo que su ficha, sin el PIN. */
    public function paraCopia(Telefono $t): array
    {
        return $this->formato($t->makeHidden('taller')) + ['cobros_total' => (float) $t->pagos->sum('monto')];
    }

    public function show(Telefono $telefono)
    {
        $telefono->load('locatario', 'pagos');
        $telefono->makeVisible('pin');

        return response()->json($this->formato($telefono) + ['cobros_total' => (float) $telefono->pagos->sum('monto')]);
    }

    protected function validar(Request $r): array
    {
        return $r->validate([
            'locatario' => ['required', 'string', 'max:255'],
            'whatsapp' => ['nullable', 'regex:/^[\d\s\-\+\(\)]{10,20}$/'],
            'prioridad' => ['required', Rule::in(Telefono::PRIORIDADES)],
            'fecha_recibido' => ['required', 'date'],
            'modelo' => ['required', 'string', 'max:255'],
            'serie' => ['nullable', 'string', 'max:100'],
            'imei' => ['nullable', 'string', 'max:30'],
            'pin' => ['nullable', 'string', 'max:100'],
            'trabajo' => ['nullable', 'string', 'max:255'],
            'notas' => ['nullable', 'string', 'max:255'],
            'total' => ['required', 'numeric', 'min:0'],
            // gasto (créditos, servidor o pieza): solo el dueño; sin permiso se ignora
            'costo' => ['nullable', 'numeric', 'min:0'],
            'pagado' => ['required', 'numeric', 'min:0'],
            'resultado' => ['required', Rule::in(Telefono::RESULTADOS)],
            'motivo_no_quedo' => ['nullable', 'string', 'max:255'],
            'entregado' => ['nullable', 'boolean'],
        ], ['whatsapp.regex' => 'El WhatsApp debe tener al menos 10 dígitos.']);
    }

    /** Guarda los datos del formulario; devuelve el estatus que tenía antes. */
    protected function guardar(Request $r, Telefono $t): ?string
    {
        $d = $this->validar($r);
        $antes = $t->exists ? $t->resultado : null;
        $nuevo = ! $t->exists;
        // al pasar a "No quedó" se pide el motivo (va en el aviso al locatario); los que ya estaban así lo conservan
        $motivo = trim((string) ($d['motivo_no_quedo'] ?? ''));
        if ($d['resultado'] === Telefono::NO_QUEDO && $motivo === '') {
            if ($antes !== Telefono::NO_QUEDO) {
                throw ValidationException::withMessages(['motivo_no_quedo' => 'Escribe por qué no quedó.']);
            }
            $motivo = (string) $t->motivo_no_quedo;
        }
        $d['motivo_no_quedo'] = $d['resultado'] === Telefono::NO_QUEDO ? ($motivo ?: null) : null;

        DB::transaction(function () use ($r, $d, $t, $nuevo) {
            $loc = Locatario::porNombre($d['locatario']);
            $whats = preg_replace('/\D/', '', (string) ($d['whatsapp'] ?? ''));
            if ($whats !== ($loc->whatsapp ?? '')) {
                $loc->update(['whatsapp' => $whats === '' ? null : $whats]);
            }
            $entregado = $r->boolean('entregado');
            $t->fill([
                'locatario_id' => $loc->id,
                'prioridad' => $d['prioridad'],
                'fecha_recibido' => $d['fecha_recibido'],
                'modelo' => trim($d['modelo']),
                'serie' => trim($d['serie'] ?? '') !== '' ? strtoupper(trim($d['serie'])) : null,
                'imei' => trim($d['imei'] ?? '') !== '' ? preg_replace('/\s+/', '', $d['imei']) : null,
                'pin' => trim($d['pin'] ?? '') !== '' ? trim($d['pin']) : null,
                'trabajo' => trim($d['trabajo'] ?? ''),
                'notas' => trim($d['notas'] ?? ''),
                'total' => $d['total'],
                'resultado' => $d['resultado'],
                'motivo_no_quedo' => $d['motivo_no_quedo'],
                'fecha_entrega' => $entregado ? ($t->entregado ? $t->fecha_entrega : now()) : null,
                'entregado' => $entregado,
            ]);
            if ($r->user()->can('ordenes.ver_costos') && $r->has('costo')) {
                $t->costo = $d['costo'];
            }
            if ($nuevo) {
                $t->user_id = auth()->id();
                $t->pagado = 0;
            }
            $t->save();
            $t->setRelation('locatario', $loc);
            $t->cambiarPagado((float) $d['pagado'], $nuevo ? 'Anticipo' : 'Ajuste de pago');
        });

        return $antes;
    }

    public function store(Request $r)
    {
        $t = new Telefono;
        $this->guardar($r, $t);

        return response()->json([
            'message' => "Guardado teléfono #{$t->id} ({$t->modelo}).",
            'telefono' => $this->formato($t),
            'aviso' => $this->avisoSiQuedoListo($t, null),
        ], 201);
    }

    public function update(Request $r, Telefono $telefono)
    {
        $antes = $this->guardar($r, $telefono);

        return response()->json([
            'message' => "Cambios guardados en #{$telefono->id}.",
            'telefono' => $this->formato($telefono),
            'aviso' => $this->avisoSiQuedoListo($telefono, $antes),
        ]);
    }

    public function destroy(Request $r, Telefono $telefono)
    {
        DB::transaction(function () use ($r, $telefono) {
            $cobrado = (float) $telefono->pagos()->sum('monto');
            \App\Models\Bitacora::registrar('borrado', "Borró el teléfono {$telefono->modelo}".($telefono->imei ? " (IMEI {$telefono->imei})" : '')
                .' de '.($telefono->locatario?->nombre ?? 'un locatario')
                .($cobrado > 0 ? ($r->input('cobros') === 'quitar' ? ' y quitó sus cobros ('.dinero($cobrado).')' : '') : '').'.',
                ['telefono_id' => $telefono->id, 'cobrado' => $cobrado]);
            if ($r->input('cobros') === 'quitar') {
                $telefono->pagos()->delete(); // fue un error de captura
            }
            // el saldo a favor que se usó en él regresa al locatario
            Credito::where('telefono_id', $telefono->id)->where('tipo', Credito::APLICADO)->delete();
            $telefono->delete();
        });

        return response()->json(null, 204);
    }

    /**
     * Liquidar varios teléfonos de una vez (casillas de la tabla): cada uno se paga completo con la misma
     * forma de pago. Se saltan los que ya están pagados o no quedaron, y se dice cuáles.
     */
    public function liquidarVarios(Request $r)
    {
        $d = $r->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
            'metodo' => ['required', Rule::in(Venta::METODOS)],
            // el motivo queda en el concepto de cada pago: se ve en el historial del teléfono y en el corte
            'motivo' => ['required', 'string', 'max:150'],
        ], [
            'ids.required' => 'Marca al menos un teléfono.',
            'metodo.required' => 'Elige cómo pagó.',
            'motivo.required' => 'Escribe el motivo del pago masivo.',
        ]);
        $motivo = preg_replace('/\s+/', ' ', trim($d['motivo']));

        [$liquidados, $total, $saltados] = DB::transaction(function () use ($d, $motivo) {
            $porLiquidar = [];
            $saltados = [];
            // los modelos filtran solos por taller y sucursal: un id ajeno simplemente no aparece
            $telefonos = Telefono::whereIn('id', array_unique($d['ids']))->orderBy('id')->lockForUpdate()->get();
            foreach ($telefonos as $t) {
                if ($t->resultado === Telefono::NO_QUEDO) {
                    $saltados[] = "#{$t->id} no quedó";
                } elseif ($t->saldo <= 0) {
                    $saltados[] = "#{$t->id} ya estaba pagado";
                } else {
                    $porLiquidar[] = $t;
                }
            }
            $n = count($porLiquidar);
            $concepto = mb_substr('Pago masivo ('.($n === 1 ? '1 teléfono' : "{$n} teléfonos").'): '.$motivo, 0, 255);
            $total = 0.0;
            foreach ($porLiquidar as $t) {
                $total += $t->saldo;
                $t->cambiarPagado((float) $t->total, $concepto, $d['metodo']);
                // también en las notas del equipo, para verlo en la lista (sin pasar del largo del campo)
                $marca = 'Pagado '.now()->format('d/m/Y').': '.$motivo;
                $t->update(['notas' => mb_substr(trim(($t->notas ? $t->notas.' | ' : '').$marca), 0, 255)]);
            }

            return [array_map(fn (Telefono $t) => $t->id, $porLiquidar), round($total, 2), $saltados];
        });

        if (! $liquidados) {
            return response()->json(['message' => 'No había nada que liquidar'.($saltados ? ': '.implode(', ', $saltados).'.' : '.')], 422);
        }
        $n = count($liquidados);

        return response()->json([
            'message' => ($n === 1 ? '1 teléfono liquidado' : "{$n} teléfonos liquidados").' por '.dinero($total).'.'
                .($saltados ? ' Se saltaron: '.implode(', ', $saltados).'.' : ''),
            'liquidados' => $liquidados,
            'total' => $total,
            'saltados' => $saltados,
        ]);
    }

    /** Botones rápidos de la tabla: listo, no quedó, entregado, abono, liquidar. */
    public function accion(Request $r, Telefono $telefono)
    {
        $t = $telefono;
        $aviso = null;
        $accion = $r->input('accion');
        if (in_array($accion, ['abono', 'liquidar'], true)) {
            abort_unless($r->user()->can('telefonos.cobrar'), 403);
        } else {
            abort_unless($r->user()->can('telefonos.editar'), 403);
        }

        switch ($accion) {
            case 'listo':
            case 'noquedo':
                $estatus = $accion === 'listo' ? Telefono::LISTO : Telefono::NO_QUEDO;
                $antes = $t->resultado;
                // hecho sin conexión: el botón se presionó viendo otro estatus; se compara contra ese
                if (($visto = SinConexion::base('resultado')) !== null
                    && SinConexion::yaEstaba('resultado', $antes, $visto === $estatus ? Telefono::EN_TALLER : $estatus, "#{$t->id} {$t->modelo}", fn ($e) => $e)) {
                    $mensaje = "#{$t->id} {$t->modelo}: ya estaba {$antes}.";
                    break;
                }
                // presionar el mismo estatus otra vez lo regresa a "En taller"
                $nuevo = $antes === $estatus ? Telefono::EN_TALLER : $estatus;
                // "No quedó" pide el motivo: va en el aviso por WhatsApp
                $motivo = null;
                if ($nuevo === Telefono::NO_QUEDO) {
                    $motivo = trim((string) $r->validate(['motivo' => ['required', 'string', 'max:255']],
                        ['motivo.required' => 'Escribe por qué no quedó.'])['motivo']);
                }
                $t->update(['resultado' => $nuevo, 'motivo_no_quedo' => $motivo]);
                $mensaje = "#{$t->id} {$t->modelo}: ahora está {$t->resultado}.";
                $aviso = $this->avisoSiQuedoListo($t, $antes);
                break;
            case 'entregado':
                if (($visto = SinConexion::base('entregado')) !== null
                    && SinConexion::yaEstaba('entregado', $t->entregado, ! $visto, "#{$t->id} {$t->modelo}", fn ($e) => $e ? 'ENTREGADO' : 'SIN ENTREGAR')) {
                    $mensaje = "#{$t->id}: ".($t->entregado ? 'ya estaba entregado.' : 'ya no estaba entregado.');
                    break;
                }
                if ($t->entregado) {
                    $t->update(['entregado' => false, 'fecha_entrega' => null]);
                    $mensaje = "#{$t->id}: se le quitó la entrega.";
                } else {
                    $t->update(['entregado' => true, 'fecha_entrega' => SinConexion::capturado() ?? now()]);
                    $mensaje = "#{$t->id} entregado.".($t->saldo > 0 ? ' Ojo: aún debe '.dinero($t->saldo).'.' : '');
                }
                break;
            case 'abono':
                $monto = (float) $r->validate(['monto' => ['required', 'numeric', 'gt:0']])['monto'];
                if (SinConexion::activa() && round($monto - max(0, $t->saldo), 2) > 0) {
                    SinConexion::avisar("El teléfono #{$t->id} {$t->modelo} recibió ".dinero($monto).' sin conexión y solo debía '.dinero(max(0, $t->saldo)).'. Hay '
                        .dinero($monto - max(0, $t->saldo)).' de más.', ['telefono_id' => $t->id]);
                }
                $t->cambiarPagado((float) $t->pagado + $monto, 'Abono');
                $mensaje = 'Abono de '.dinero($monto)." a #{$t->id}. Saldo: ".dinero($t->saldo).'.';
                break;
            case 'liquidar':
                if ($t->resultado === Telefono::NO_QUEDO) {
                    return response()->json(['message' => 'Este teléfono no quedó: no se cobra.'], 422);
                }
                if ($t->saldo <= 0) {
                    return response()->json(['message' => 'Este teléfono ya está pagado.'], 422);
                }
                $saldo = $t->saldo;
                $t->cambiarPagado((float) $t->total, 'Liquidación');
                $mensaje = "#{$t->id} liquidado (".dinero($saldo).').';
                break;
            default:
                abort(400);
        }

        return response()->json(['message' => $mensaje, 'aviso' => $aviso, 'telefono' => $this->formato($t->fresh(['locatario', 'taller']))] + SinConexion::avisos());
    }

    /** Si acaba de pasar a LISTO, deja listo el botón para avisar por WhatsApp. */
    /** Si acaba de quedar listo o no quedó, deja listo el botón para avisar por WhatsApp (con el motivo, si no quedó). */
    protected function avisoSiQuedoListo(Telefono $t, ?string $antes): ?array
    {
        // ya entregado: no se le dice que pase por él
        if ($t->entregado || ! in_array($t->resultado, [Telefono::LISTO, Telefono::NO_QUEDO], true) || $antes === $t->resultado) {
            return null;
        }
        $t->loadMissing('locatario');
        $que = $t->resultado === Telefono::LISTO ? 'ya está listo' : 'no quedó ('.$t->motivo_no_quedo.')';

        return [
            'texto' => "¿Avisar a {$t->locatario->nombre} que su {$t->modelo} {$que}?",
            'url' => WhatsApp::aviso($t),
            'sin_numero' => ! $t->locatario->whatsapp,
        ];
    }

    public function exportar(Request $r): \Symfony\Component\HttpFoundation\Response
    {
        $q = $this->filtrar($r);
        $costos = $r->user()->can('ordenes.ver_costos');   // gasto y ganancia solo para el dueño

        $filas = [array_merge(['Id', 'Prioridad', 'Recibido', 'Locatario', 'Modelo', 'Serie', 'IMEI', 'Trabajo', 'Notas', 'Total', 'Pagado',
            'Saldo', 'Pago', 'Estatus', 'Entrega', 'Entregado el'], $costos ? ['Gasto', 'Ganancia'] : [])];
        foreach ($q->cursor() as $t) {
            $filas[] = array_merge([$t->id, $t->prioridad, $t->fecha_recibido->format('d/m/Y'), $t->locatario->nombre,
                $t->modelo, (string) $t->serie, (string) $t->imei, $t->trabajo, $t->notas, $t->total, $t->pagado, number_format($t->saldo, 2, '.', ''),
                $t->estado_pago, $t->resultado, $t->entregado ? 'ENTREGADO' : 'POR ENTREGAR',
                $t->fecha_entrega?->format('d/m/Y H:i')], $costos ? [$t->costo, number_format($t->ganancia, 2, '.', '')] : []);
        }

        return \App\Support\Excel::descargar(\App\Support\Excel::nombre('telefonos'), [['nombre' => 'Teléfonos', 'filas' => $filas]]);
    }
}
