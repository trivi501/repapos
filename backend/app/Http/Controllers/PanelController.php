<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Locatario;
use App\Models\OrdenReparacion;
use App\Models\Pago;
use App\Models\Salida;
use App\Models\Telefono;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaDetalle;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Datos de las gráficas del panel. Cada gráfica tiene su permiso: solo se calcula y se entrega lo que el
 * usuario puede ver. Los modelos filtran solos por taller y sucursal.
 */
class PanelController extends Controller
{
    public const GRAFICAS = ['panel.ingresos', 'panel.ventas', 'panel.reparaciones', 'panel.telefonos', 'panel.cobranza', 'panel.usuarios'];

    private const MAXIMO_FILAS = 8;

    public function index(Request $r)
    {
        $dias = (int) ($r->validate(['dias' => ['nullable', Rule::in([7, 30, 90])]])['dias'] ?? 30);
        $desde = today()->subDays($dias - 1);
        $hasta = today()->addDay();   // exclusivo
        $calendario = collect(range(0, $dias - 1))->map(fn ($i) => $desde->copy()->addDays($i)->toDateString());

        $respuesta = ['dias' => $dias, 'fechas' => $calendario];
        $usuario = $r->user();

        if ($usuario->can('panel.ingresos')) {
            $respuesta['ingresos'] = $this->ingresos($desde, $hasta, $calendario);
        }
        if ($usuario->can('panel.ventas')) {
            $respuesta['ventas'] = $this->ventas($desde, $hasta, $calendario);
        }
        if ($usuario->can('panel.reparaciones')) {
            $respuesta['reparaciones'] = $this->reparaciones($desde, $hasta, $calendario);
        }
        if ($usuario->can('panel.telefonos')) {
            $respuesta['telefonos'] = $this->telefonos($desde, $hasta, $calendario);
        }
        if ($usuario->can('panel.cobranza')) {
            $respuesta['cobranza'] = $this->cobranza();
        }
        if ($usuario->can('panel.usuarios')) {
            $respuesta['usuarios'] = $this->usuarios($desde, $hasta);
        }

        return response()->json($respuesta);
    }

    private function ingresos(CarbonInterface $desde, CarbonInterface $hasta, Collection $calendario): array
    {
        $cobros = fn () => Pago::where('fecha', '>=', $desde)->where('fecha', '<', $hasta);
        $cobrado = $cobros()->selectRaw('DATE(fecha) as dia, SUM(monto) as total')->groupBy('dia')->pluck('total', 'dia');
        $salidas = Salida::where('fecha', '>=', $desde)->where('fecha', '<', $hasta)
            ->selectRaw('DATE(fecha) as dia, SUM(monto) as total')->groupBy('dia')->pluck('total', 'dia');

        $metodos = $cobros()->selectRaw('metodo, SUM(monto) as total')->groupBy('metodo')->orderByDesc('total')->get()
            ->filter(fn ($m) => (float) $m->total > 0)
            ->map(fn ($m) => ['nombre' => $m->metodo ?: 'Sin indicar', 'valor' => round((float) $m->total, 2)])
            ->values();

        return [
            'cobrado' => $this->porDia($calendario, $cobrado),
            'salidas' => $this->porDia($calendario, $salidas),
            'total_cobrado' => round((float) $cobrado->sum(), 2),
            // el mismo número de días justo antes, para comparar
            'anterior_cobrado' => round((float) Pago::where('fecha', '>=', $desde->copy()->subDays($calendario->count()))->where('fecha', '<', $desde)->sum('monto'), 2),
            'total_salidas' => round((float) $salidas->sum(), 2),
            'metodos' => $metodos,
        ];
    }

    private function ventas(CarbonInterface $desde, CarbonInterface $hasta, Collection $calendario): array
    {
        $ventas = fn () => Venta::where('estatus', '!=', Venta::CANCELADA)->where('created_at', '>=', $desde)->where('created_at', '<', $hasta);
        $porDia = $ventas()->selectRaw('DATE(created_at) as dia, SUM(total - devuelto) as total')->groupBy('dia')->pluck('total', 'dia');

        $productos = VentaDetalle::whereIn('venta_id', $ventas()->select('ventas.id'))
            ->selectRaw('nombre, SUM(cantidad - devuelto) as piezas')
            ->groupBy('nombre')->havingRaw('SUM(cantidad - devuelto) > 0')
            ->orderByDesc('piezas')->limit(self::MAXIMO_FILAS)->get()
            ->map(fn ($p) => ['nombre' => $p->nombre, 'valor' => (int) $p->piezas]);

        return [
            'importes' => $this->porDia($calendario, $porDia),
            'total' => round((float) $porDia->sum(), 2),
            'numero' => $ventas()->count(),
            'anterior_total' => round((float) Venta::where('estatus', '!=', Venta::CANCELADA)
                ->where('created_at', '>=', $desde->copy()->subDays($calendario->count()))->where('created_at', '<', $desde)->selectRaw('COALESCE(SUM(total - devuelto), 0) as t')->value('t'), 2),
            'productos' => $productos,
        ];
    }

    private function reparaciones(CarbonInterface $desde, CarbonInterface $hasta, Collection $calendario): array
    {
        $abiertas = OrdenReparacion::abiertas()
            ->selectRaw('estado, COUNT(*) as n')->groupBy('estado')->pluck('n', 'estado');
        $recibidas = fn () => OrdenReparacion::where('fecha_recepcion', '>=', $desde)->where('fecha_recepcion', '<', $hasta);

        $porDiaRecibidas = $recibidas()->selectRaw('DATE(fecha_recepcion) as dia, COUNT(*) as n')->groupBy('dia')->pluck('n', 'dia');
        $porDiaEntregadas = OrdenReparacion::where('fecha_entrega_real', '>=', $desde)->where('fecha_entrega_real', '<', $hasta)
            ->selectRaw('DATE(fecha_entrega_real) as dia, COUNT(*) as n')->groupBy('dia')->pluck('n', 'dia');

        return [
            'recibidas_dias' => $this->porDia($calendario, $porDiaRecibidas),
            'entregadas_dias' => $this->porDia($calendario, $porDiaEntregadas),
            'estados' => collect(OrdenReparacion::ESTADOS)
                ->filter(fn ($e) => $abiertas->has($e))
                ->map(fn ($e) => ['estado' => $e, 'valor' => (int) $abiertas[$e]])
                ->values(),
            'abiertas' => (int) $abiertas->sum(),
            'recibidas' => (int) $porDiaRecibidas->sum(),
            'entregadas' => (int) $porDiaEntregadas->sum(),
            // listas y esperando al cliente: las más viejas primero
            'por_entregar' => OrdenReparacion::abiertas()->where('estado', OrdenReparacion::LISTO)
                ->with(['cliente:id,nombre,apellido', 'equipo:id,marca,modelo,tipo'])
                ->orderBy('terminado_at')->orderBy('id')->limit(6)->get()
                ->map(fn (OrdenReparacion $o) => [
                    'id' => $o->id, 'folio' => $o->folio, 'cliente' => $o->cliente?->nombre_completo,
                    'equipo' => $o->equipo?->nombre, 'saldo' => $o->saldo,
                    'desde' => ($o->terminado_at ?? $o->updated_at)?->toDateString(),
                ]),
        ];
    }

    /** Permiso aparte: deja ver cuántas dio de alta cada compañero y quiénes son los clientes que más traen. */
    private function usuarios(CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $recibidas = fn () => OrdenReparacion::where('fecha_recepcion', '>=', $desde)->where('fecha_recepcion', '<', $hasta);

        // quién dio de alta más reparaciones en el periodo, y cuántas de ésas ya se entregaron
        $porUsuario = $recibidas()
            ->selectRaw('user_id, COUNT(*) as n, SUM(CASE WHEN fecha_entrega_real IS NULL THEN 0 ELSE 1 END) as hechas')
            ->groupBy('user_id')->orderByDesc('n')->get();
        $nombres = User::whereIn('id', $porUsuario->pluck('user_id')->filter())->pluck('name', 'id');

        // clientes que más reparaciones trajeron en el periodo
        $porCliente = $recibidas()->whereNotNull('cliente_id')
            ->selectRaw('cliente_id, COUNT(*) as n, SUM(CASE WHEN fecha_entrega_real IS NULL THEN 0 ELSE 1 END) as hechas')
            ->groupBy('cliente_id')->orderByDesc('n')->limit(self::MAXIMO_FILAS)->get();
        $clientes = Cliente::whereIn('id', $porCliente->pluck('cliente_id'))->get()->keyBy('id');

        return [
            'por_usuario' => $porUsuario->map(fn ($u) => [
                'nombre' => $u->user_id ? ($nombres[$u->user_id] ?? 'Usuario borrado') : 'Sin usuario',
                'valor' => (int) $u->n, 'parte' => (int) $u->hechas,
            ])->values(),
            'por_cliente' => $porCliente->map(fn ($c) => [
                'nombre' => $clientes->get($c->cliente_id)?->nombre_completo ?? 'Cliente borrado',
                'valor' => (int) $c->n, 'parte' => (int) $c->hechas,
            ])->values(),
        ];
    }

    private function telefonos(CarbonInterface $desde, CarbonInterface $hasta, Collection $calendario): array
    {
        $recibidos = Telefono::where('fecha_recibido', '>=', $desde)->where('fecha_recibido', '<', $hasta)
            ->selectRaw('DATE(fecha_recibido) as dia, COUNT(*) as total')->groupBy('dia')->pluck('total', 'dia');
        $entregados = Telefono::where('entregado', true)->where('fecha_entrega', '>=', $desde)->where('fecha_entrega', '<', $hasta)
            ->selectRaw('DATE(fecha_entrega) as dia, COUNT(*) as total')->groupBy('dia')->pluck('total', 'dia');
        $pendientes = Telefono::where('entregado', false)->selectRaw('resultado, COUNT(*) as n')->groupBy('resultado')->pluck('n', 'resultado');

        return [
            'recibidos' => $this->porDia($calendario, $recibidos),
            'entregados' => $this->porDia($calendario, $entregados),
            'en_taller' => (int) ($pendientes[Telefono::EN_TALLER] ?? 0),
            'listos' => (int) ($pendientes[Telefono::LISTO] ?? 0),
            'no_quedaron' => (int) ($pendientes[Telefono::NO_QUEDO] ?? 0),
            // listos sin entregar: los más viejos primero
            'por_entregar' => Telefono::where('entregado', false)->where('resultado', Telefono::LISTO)
                ->with('locatario:id,nombre')->orderBy('fecha_recibido')->orderBy('id')->limit(6)->get()
                ->map(fn (Telefono $t) => [
                    'id' => $t->id, 'modelo' => $t->modelo, 'locatario' => $t->locatario?->nombre,
                    'saldo' => $t->saldo, 'desde' => $t->fecha_recibido?->toDateString(),
                ]),
        ];
    }

    /** Lo mismo que suma el resumen por locatario: teléfonos con saldo y ventas a crédito. */
    private function cobranza(): array
    {
        $deudas = Telefono::conSaldo()->selectRaw('locatario_id, SUM(total - pagado) as debe')->groupBy('locatario_id')->pluck('debe', 'locatario_id');
        $ventas = Venta::conSaldo()->whereNotNull('locatario_id')->whereRaw('total - devuelto > pagado')
            ->selectRaw('locatario_id, SUM(total - devuelto - pagado) as debe')->groupBy('locatario_id')->pluck('debe', 'locatario_id');

        $porLocatario = $deudas->keys()->merge($ventas->keys())->unique()
            ->mapWithKeys(fn ($id) => [$id => round((float) ($deudas[$id] ?? 0) + (float) ($ventas[$id] ?? 0), 2)])
            ->sortDesc();

        $nombres = Locatario::whereIn('id', $porLocatario->keys()->take(self::MAXIMO_FILAS))->pluck('nombre', 'id');
        $filas = $porLocatario->take(self::MAXIMO_FILAS)
            ->map(fn ($debe, $id) => ['nombre' => $nombres[$id] ?? 'Sin nombre', 'valor' => $debe])
            ->values();

        $resto = $porLocatario->skip(self::MAXIMO_FILAS);
        if ($resto->isNotEmpty()) {
            $filas->push(['nombre' => "Otros ({$resto->count()})", 'valor' => round((float) $resto->sum(), 2)]);
        }

        // la lista se corta en MAXIMO_FILAS (+ "Otros"): "deudores" es cuántos deben en realidad
        return ['total' => round((float) $porLocatario->sum(), 2), 'deudores' => $porLocatario->count(), 'locatarios' => $filas];
    }

    /** Un valor por cada día del periodo, con cero en los días sin movimientos. */
    private function porDia(Collection $calendario, Collection $valores): array
    {
        return $calendario->map(fn ($dia) => round((float) ($valores[$dia] ?? 0), 2))->all();
    }
}
