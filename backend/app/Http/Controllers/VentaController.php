<?php

namespace App\Http\Controllers;

use App\Models\Ajuste;
use App\Models\AperturaCaja;
use App\Models\Locatario;
use App\Models\Producto;
use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Support\Documentos;
use App\Support\Inventario;
use App\Support\OtrosLocales;
use App\Support\SinConexion;
use App\Support\WhatsApp;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Punto de venta: venta de mostrador de productos del inventario. */
class VentaController extends Controller
{
    public function index(Request $r)
    {
        $desde = $r->filled('desde') ? Carbon::parse($r->input('desde'))->startOfDay() : today();
        $hasta = $r->filled('hasta') ? Carbon::parse($r->input('hasta'))->startOfDay() : today();
        if ($hasta->lt($desde)) {
            $hasta = $desde->copy();
        }
        $ventas = Venta::with('detalles', 'user')
            // "a crédito con saldo": todas las que deben, sin importar la fecha
            ->when($r->boolean('credito'), fn ($q) => $q->conSaldo(),
                fn ($q) => $q->where('created_at', '>=', $desde)->where('created_at', '<', $hasta->copy()->addDay()))
            ->orderByDesc('id')->get();
        $ventas->where('metodo', Venta::MIXTO)->load('pagos');
        $pagadas = $ventas->where('estatus', '!=', Venta::CANCELADA);
        // la ganancia solo la ve el dueño (el mismo permiso que los costos de las reparaciones)
        $verCostos = $r->user()->can('ordenes.ver_costos');

        return response()->json([
            'ventas' => $ventas->map(fn (Venta $v) => $this->formato($v) + ($verCostos ? ['ganancia' => $v->ganancia] : []))->values(),
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'resumen' => [
                'ventas' => $pagadas->count(),
                'total' => $pagadas->sum(fn ($v) => $v->neto),
                'por_cobrar' => $pagadas->sum(fn ($v) => $v->saldo),
                ...($verCostos ? ['ganancia' => $pagadas->sum(fn ($v) => $v->ganancia)] : []),
                'cliente' => $pagadas->where('tipo', Venta::CLIENTE)->sum(fn ($v) => $v->neto),
                'locatario' => $pagadas->where('tipo', Venta::LOCATARIO)->sum(fn ($v) => $v->neto),
                // las de pago mixto se reparten en cada forma; lo devuelto sale del efectivo
                'metodos' => collect([...Venta::METODOS, Venta::CREDITO])->mapWithKeys(fn ($m) => [$m => round($pagadas->where('metodo', $m)->sum(fn ($v) => $v->neto)
                    + $pagadas->where('metodo', Venta::MIXTO)->sum(fn ($v) => ($v->desglose()[$m] ?? 0) - ($m === Venta::EFECTIVO ? (float) $v->devuelto : 0)), 2)]),
            ],
        ]);
    }

    private function formato(Venta $v): array
    {
        return $v->toArray() + ['neto' => $v->neto, 'saldo' => $v->saldo, 'cambio' => $v->cambio]
            + ($v->metodo === Venta::MIXTO ? ['desglose' => $v->desglose()] : []);
    }

    /** Catálogo con la existencia de la sucursal actual, para buscar sin volver a preguntar al servidor. */
    public function catalogo()
    {
        $enOtras = \App\Support\Inventario::enOtras();
        $productos = Producto::with('existencia')->orderBy('nombre')->get()->map(fn ($p) => [
            'id' => $p->id, 'nombre' => $p->nombre, 'codigo' => $p->codigo, 'categoria' => $p->categoria,
            'precio' => $p->precioPara(Venta::CLIENTE), 'precio_locatario' => $p->precioPara(Venta::LOCATARIO),
            'existencia' => $p->existencia->cantidad ?? 0,
            'imagen_url' => $p->imagenUrl(),
            // piezas en otras sucursales y almacenes: si aquí no hay, se puede ver dónde y traerlas
            'en_otras' => $enOtras[$p->id] ?? 0,
        ]);

        return response()->json(['productos' => $productos,
            'locales' => VentaDetalle::deOtroLocal()->distinct()->orderBy('local_origen')->pluck('local_origen'),
            'locatarios' => Locatario::orderBy('nombre')->pluck('nombre'),
            // null = se puede vender; si no, por qué (caja cerrada o abierta desde otro día)
            'sin_caja' => AperturaCaja::motivoSinVenta(),
            // se quedó abierta de otro día: primero se cierra
            'caja_por_cerrar' => AperturaCaja::motivoSinVenta() !== null && AperturaCaja::actual() !== null]);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'lineas' => ['required', 'array', 'min:1'],
            // cada renglón: un producto del catálogo, un alta exprés, algo conseguido en otro local o un producto común
            'lineas.*.producto_id' => ['nullable', 'integer'],
            'lineas.*.bodega' => ['nullable', 'boolean'],
            'lineas.*.express' => ['nullable', 'array'],
            'lineas.*.express.nombre' => ['required_with:lineas.*.express', 'string', 'max:255'],
            'lineas.*.express.codigo' => ['nullable', 'string', 'max:60'],
            'lineas.*.express.categoria' => ['nullable', 'string', 'max:100'],
            'lineas.*.express.costo' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'lineas.*.express.piezas' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'lineas.*.externo' => ['nullable', 'array'],
            'lineas.*.externo.nombre' => ['required_with:lineas.*.externo', 'string', 'max:255'],
            'lineas.*.externo.local' => ['required_with:lineas.*.externo', 'string', 'max:120'],
            'lineas.*.externo.costo' => ['required_with:lineas.*.externo', 'numeric', 'min:0', 'max:9999999'],
            'lineas.*.externo.pagado' => ['nullable', Rule::in(OtrosLocales::FORMAS)],
            // producto común: solo para esta venta, no está ni entra al inventario (recargas, algo suelto)
            'lineas.*.comun' => ['nullable', 'array'],
            'lineas.*.comun.nombre' => ['required_with:lineas.*.comun', 'string', 'max:255'],
            'lineas.*.comun.costo' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'lineas.*.cantidad' => ['required', 'integer', 'min:1', 'max:10000'],
            'lineas.*.precio' => ['required', 'numeric', 'min:0'],
            'descuento' => ['nullable', 'numeric', 'min:0'],
            'metodo' => ['required', Rule::in([...Venta::METODOS, Venta::CREDITO, Venta::MIXTO])],
            // pago mixto: cuánto con cada forma
            'pagos' => ['required_if:metodo,'.Venta::MIXTO, 'nullable', 'array'],
            'pagos.*.metodo' => ['required', Rule::in(Venta::METODOS)],
            'pagos.*.monto' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'tipo' => ['nullable', Rule::in([Venta::CLIENTE, Venta::LOCATARIO])],
            'locatario' => ['required_if:tipo,'.Venta::LOCATARIO, 'nullable', 'string', 'max:255'],
            'recibido' => ['nullable', 'numeric', 'min:0'],
            'cliente_nombre' => ['nullable', 'string', 'max:120'],
            'cliente_telefono' => ['nullable', 'regex:/^[\d\s\-\+\(\)]{10,20}$/'],
        ], [
            'lineas.required' => 'Agrega al menos un producto.',
            'lineas.*.express.nombre.required_with' => 'Escribe el nombre del producto.',
            'lineas.*.comun.nombre.required_with' => 'Escribe el nombre del producto.',
            'lineas.*.externo.nombre.required_with' => 'Escribe el nombre del producto.',
            'lineas.*.externo.local.required_with' => 'Escribe de qué local se trajo.',
            'lineas.*.externo.costo.required_with' => 'Escribe en cuánto se consiguió.',
            'locatario.required_if' => 'Elige a qué locatario se le vende.',
            'cliente_telefono.regex' => 'El teléfono del cliente debe tener al menos 10 dígitos.',
        ]);

        // solo productos del catálogo de este taller
        $productos = Producto::whereIn('id', collect($d['lineas'])->pluck('producto_id'))->get()->keyBy('id');
        $lineas = [];
        foreach ($d['lineas'] as $l) {
            $base = ['cantidad' => (int) $l['cantidad'], 'precio' => (float) $l['precio']];
            abort_if(count(array_filter([$l['producto_id'] ?? null, $l['express'] ?? null, $l['externo'] ?? null, $l['comun'] ?? null])) !== 1, 422, 'Hay un producto mal capturado en la venta.');
            if (! empty($l['comun'])) {
                $lineas[] = $base + ['comun' => $l['comun']];
                continue;
            }
            if (! empty($l['externo'])) {
                abort_if(($l['externo']['pagado'] ?? null) && ! $r->user()->can('salidas.crear'), 403, 'No tienes permiso para registrar pagos a otros locales.');
                $lineas[] = $base + ['externo' => $l['externo']];
                continue;
            }
            // meter piezas al inventario al vender pide el mismo permiso que una entrada
            abort_if((! empty($l['express']) || ! empty($l['bodega'])) && ! $r->user()->can('inventario.movimiento'), 403, 'No tienes permiso para dar entrada a productos de bodega.');
            if (! empty($l['express'])) {
                $lineas[] = $base + ['express' => $l['express']];
                continue;
            }
            $p = $productos->get($l['producto_id']);
            abort_unless($p, 404);
            $lineas[] = $base + ['producto' => $p, 'bodega' => ! empty($l['bodega'])];
        }

        // venta a locatario: tiene que ser uno de la lista del taller
        $locatario = null;
        if (($d['tipo'] ?? Venta::CLIENTE) === Venta::LOCATARIO) {
            $locatario = Locatario::whereRaw('LOWER(nombre) = ?', [mb_strtolower(trim($d['locatario']))])->first();
            if (! $locatario) {
                return response()->json(['message' => "No existe el locatario \"{$d['locatario']}\". Elígelo de la lista."], 422);
            }
        }

        try {
            $venta = Inventario::vender($lineas, (float) ($d['descuento'] ?? 0), $d['metodo'],
                isset($d['recibido']) && $d['recibido'] !== '' ? (float) $d['recibido'] : null,
                $d['cliente_nombre'] ?? '', $d['cliente_telefono'] ?? '', $locatario,
                collect($d['pagos'] ?? [])->groupBy('metodo')->map(fn ($g) => $g->sum('monto'))->all());
        } catch (HttpResponseException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $mensaje = $venta->metodo === Venta::CREDITO
            ? "Venta {$venta->folio} a crédito a {$venta->cliente_nombre}: debe ".dinero($venta->saldo).'.'
            : "Venta {$venta->folio} cobrada: ".dinero($venta->total).($venta->cambio > 0 ? '. Cambio: '.dinero($venta->cambio) : '').'.';

        return response()->json(['message' => $mensaje, 'venta' => ['id' => $venta->id, 'folio' => $venta->folio]] + SinConexion::avisos(), 201);
    }

    public function show(Venta $venta)
    {
        return response()->json($this->ficha($venta->load('detalles', 'user', 'pagos')));
    }

    /** La venta con todo lo de su ficha (ya con detalles, usuario y pagos cargados). */
    public function ficha(Venta $venta): array
    {
        $verCostos = (bool) auth()->user()?->can('ordenes.ver_costos');
        $venta->detalles->each(function (VentaDetalle $d) use ($venta, $verCostos) {
            $d->setRelation('venta', $venta->withoutRelations());
            $d->makeVisible(['local_origen', ...($verCostos ? ['costo'] : [])])->makeHidden('venta');
            if ($d->local_origen !== null) {
                $d->setAttribute('local_pagado', $d->debe_local == 0);
            }
        });

        return $this->formato($venta) + ($verCostos ? ['ganancia' => $venta->ganancia] : []) + [
            'whatsapp' => WhatsApp::enlaceTicketVenta($venta),
            'pdf_publico' => route('venta.pdf', $venta->token),
        ];
    }

    /** Datos del ticket para impresora de 58/80 mm o carta. */
    public function ticket(Venta $venta)
    {
        $venta->load('detalles', 'sucursal', 'taller', 'user', 'pagos');

        return response()->json([
            'venta' => $this->formato($venta),
            'taller' => $venta->taller->only(['nombre', 'whatsapp']) + ['logo_url' => $venta->taller->logoUrl()],
            'pie' => Ajuste::valor('pie_ticket_venta', Ajuste::PIE_TICKET_VENTA),
        ]);
    }

    public function pdf(Venta $venta)
    {
        return Documentos::pdfVenta($venta)->stream(Documentos::nombreVenta($venta));
    }

    /** PDF del ticket con el enlace que se manda por WhatsApp (sin iniciar sesión). */
    public function pdfPublico(string $token)
    {
        $venta = Venta::withoutGlobalScopes()->where('token', $token)->firstOrFail();

        return Documentos::pdfVenta($venta)->stream(Documentos::nombreVenta($venta));
    }

    public function abonar(Request $r, Venta $venta)
    {
        $d = $r->validate(['monto' => ['required', 'numeric', 'gt:0'], 'metodo' => ['required', Rule::in(Venta::METODOS)]]);
        try {
            Inventario::abonarVenta($venta, (float) $d['monto'], $d['metodo']);
        } catch (HttpResponseException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $venta->refresh();

        return response()->json(['message' => 'Abono de '.dinero($d['monto']).' a la venta '.$venta->folio.'. '
            .($venta->saldo > 0 ? 'Resta '.dinero($venta->saldo).'.' : 'Quedó pagada.')] + SinConexion::avisos());
    }

    public function devolver(Request $r, Venta $venta)
    {
        $d = $r->validate([
            'piezas' => ['required', 'array'],
            'piezas.*' => ['nullable', 'integer', 'min:0'],
            'destino' => ['nullable', Rule::in(['efectivo', 'saldo_favor'])],
            'nota' => ['nullable', 'string', 'max:200'],
        ]);
        try {
            $res = Inventario::devolver($venta, $d['piezas'], $d['destino'] ?? 'efectivo', trim($d['nota'] ?? ''));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $msg = 'Devolución registrada por '.dinero($res['valor']).'; '.$this->destinoPiezas($venta).'.';
        $msg .= match ($res['destino']) {
            'efectivo' => ' Se le devuelven '.dinero($res['reembolso']).' en efectivo (salen de la caja).',
            'saldo_favor' => ' Quedan '.dinero($res['reembolso']).' como su saldo a favor.',
            default => $venta->fresh()->saldo > 0 ? ' Ahora debe '.dinero($venta->fresh()->saldo).'.' : '',
        };

        return response()->json(['message' => $msg]);
    }

    /** Lo que se trajo de otro local no entra al inventario: se le regresa a ese local. */
    private function destinoPiezas(Venta $venta): string
    {
        $externos = $venta->detalles()->whereNotNull('local_origen')->count();
        $propias = $venta->detalles()->whereNotNull('producto_id')->count();

        return match (true) {
            $externos === 0 && $propias === 0 => 'el inventario no cambia',
            $externos === 0 => 'las piezas regresaron al inventario',
            $propias === 0 => 'regresa las piezas al local de donde se trajeron',
            default => 'las piezas propias regresaron al inventario; lo de otros locales regrésalo a su local',
        };
    }

    public function cancelar(Venta $venta)
    {
        $pagado = (float) $venta->pagado;
        try {
            Inventario::cancelar($venta);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => "Venta {$venta->folio} cancelada: {$this->destinoPiezas($venta)} y se restaron ".dinero($pagado).' de la caja.']);
    }
}
