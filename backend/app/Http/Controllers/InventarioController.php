<?php

namespace App\Http\Controllers;

use App\Models\Movimiento;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Support\Autocontestador;
use App\Support\BuscadorPiezas;
use App\Support\Inventario;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class InventarioController extends Controller
{
    public function index(Request $r)
    {
        $productos = Producto::query()
            ->with('existencia')   // la de la sucursal actual (el modelo Existencia filtra por sucursal)
            ->when($r->filled('categoria'), fn ($q) => $q->where('categoria', $r->input('categoria')))
            ->orderBy('categoria')->orderBy('nombre')
            ->get();
        // búsqueda aproximada: "moto g54" = "MOTOROLA G54", sin importar acentos ni faltas; lo más parecido primero
        if ($r->filled('q')) {
            $ids = (new BuscadorPiezas($productos->map->only(['id', 'codigo', 'nombre', 'categoria', 'marca', 'modelos', 'calidad'])))->filtrar((string) $r->input('q'));
            $orden = array_flip($ids);
            $productos = $productos->filter(fn ($p) => isset($orden[$p->id]))->sortBy(fn ($p) => $orden[$p->id])->values();
        }
        if ($r->boolean('bajos')) {
            $productos = $productos->filter(fn ($p) => ($p->existencia->cantidad ?? 0) <= $p->minimo);
        }

        return response()->json([
            'productos' => $productos->map(fn ($p) => $p->toArray() + ['hay' => $p->existencia->cantidad ?? 0])->values(),
            'categorias' => Producto::query()->distinct()->orderBy('categoria')->pluck('categoria')->filter()->merge(Producto::CATEGORIAS)->unique()->values(),
            'sucursales' => Sucursal::where('id', '!=', Sucursal::actualId())->orderBy('nombre')->get(['id', 'nombre']),
            'valor' => $productos->sum(fn ($p) => ($p->existencia->cantidad ?? 0) * (float) $p->costo),
            'bajos' => $productos->filter(fn ($p) => ($p->existencia->cantidad ?? 0) <= $p->minimo && $p->minimo > 0)->count(),
        ]);
    }

    /** "¿Tienen pantalla de moto g54?": lo que contestaría el autocontestador, con las piezas encontradas. */
    public function buscar(Request $r)
    {
        $d = $r->validate(['q' => ['required', 'string', 'max:300']]);

        return response()->json(Autocontestador::responder($r->user()->taller_id, $d['q']));
    }

    public function show(Producto $inventario)
    {
        return response()->json($inventario);
    }

    protected function validar(Request $r): array
    {
        return $r->validate([
            'codigo' => ['nullable', 'string', 'max:60'],
            'nombre' => ['required', 'string', 'max:255'],
            'categoria' => ['nullable', 'string', 'max:100'],
            'marca' => ['nullable', 'string', 'max:60'],
            'calidad' => ['nullable', 'string', 'max:40'],
            'modelos' => ['nullable', 'string', 'max:500'],
            'costo' => ['required', 'numeric', 'min:0'],
            'precio' => ['required', 'numeric', 'min:0'],
            'precio_locatario' => ['nullable', 'numeric', 'min:0'],
            'minimo' => ['required', 'integer', 'min:0'],
            'existencia_inicial' => ['nullable', 'integer', 'min:0'],
        ]);
    }

    private function campos(array $d): array
    {
        return [
            'codigo' => trim($d['codigo'] ?? ''), 'nombre' => trim($d['nombre']), 'categoria' => trim($d['categoria'] ?? ''),
            'marca' => trim($d['marca'] ?? ''), 'modelos' => trim($d['modelos'] ?? ''), 'calidad' => trim($d['calidad'] ?? ''),
            'costo' => $d['costo'], 'precio' => $d['precio'], 'precio_locatario' => $d['precio_locatario'] ?? null, 'minimo' => $d['minimo'],
        ];
    }

    public function store(Request $r)
    {
        $d = $this->validar($r);
        $p = Producto::create($this->campos($d));
        if (($d['existencia_inicial'] ?? 0) > 0) {
            Inventario::ajuste($p, (int) $d['existencia_inicial'], 'Existencia inicial');
        }

        return response()->json(['message' => "Producto {$p->nombre} agregado.", 'producto' => $p], 201);
    }

    public function update(Request $r, Producto $inventario)
    {
        $inventario->update($this->campos($this->validar($r)));

        return response()->json(['message' => 'Producto actualizado.', 'producto' => $inventario]);
    }

    public function destroy(Producto $inventario)
    {
        $inventario->delete();

        return response()->json(null, 204);
    }

    /** Entrada, venta, ajuste o traspaso. */
    public function movimiento(Request $r, Producto $producto)
    {
        $d = $r->validate([
            'tipo' => ['required', Rule::in(['entrada', 'venta', 'ajuste', 'traspaso'])],
            'piezas' => ['required', 'integer', $r->input('tipo') === 'ajuste' ? 'min:0' : 'min:1', 'max:100000'],
            'importe' => ['nullable', 'numeric', 'min:0'],
            'destino' => ['nullable', 'integer'],
            'nota' => ['nullable', 'string', 'max:200'],
            'de_caja' => ['nullable', 'boolean'],
        ]);
        $piezas = (int) $d['piezas'];
        $nota = trim($d['nota'] ?? '');
        try {
            switch ($d['tipo']) {
                case 'entrada':
                    $costo = (float) ($d['importe'] ?? $piezas * (float) $producto->costo);
                    Inventario::entrada($producto, $piezas, $costo, $r->boolean('de_caja'), $nota);
                    $msg = "Entrada de {$piezas} x {$producto->nombre}".($r->boolean('de_caja') && $costo > 0 ? ' (salida de caja '.dinero($costo).')' : '').'.';
                    break;
                case 'venta':
                    $total = (float) ($d['importe'] ?? $piezas * (float) $producto->precio);
                    Inventario::venta($producto, $piezas, $total, $nota);
                    $msg = "Venta de {$piezas} x {$producto->nombre} por ".dinero($total).' (entró a la caja).';
                    break;
                case 'ajuste':
                    $m = Inventario::ajuste($producto, $piezas, $nota);
                    $msg = $m ? "Existencia de {$producto->nombre} ajustada a {$piezas}." : 'La existencia ya era esa; no hubo cambios.';
                    break;
                default:
                    $destino = Sucursal::findOrFail($d['destino'] ?? 0); // solo sucursales del mismo taller
                    Inventario::traspaso($producto, $piezas, $destino, $nota);
                    $msg = "Traspaso de {$piezas} x {$producto->nombre} a {$destino->nombre}.";
            }
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => $msg]);
    }

    /**
     * Lo que más sale en esta sucursal (vendido en mostrador más usado en reparaciones), de una categoría,
     * en los últimos días. Las devoluciones y cancelaciones se restan.
     */
    public function masVendidos(Request $r)
    {
        $d = $r->validate(['dias' => ['nullable', 'integer', 'in:7,30,90'], 'categoria' => ['nullable', 'string', 'max:100']]);
        $dias = (int) ($d['dias'] ?? 30);
        $categoria = trim($d['categoria'] ?? 'Pantallas');

        $ventas = [Movimiento::VENTA, Movimiento::DEVOLUCION, Movimiento::CANCELACION];
        $filas = Movimiento::query()
            ->join('productos', 'productos.id', '=', 'movimientos.producto_id')
            ->where('movimientos.created_at', '>=', now()->subDays($dias)->startOfDay())
            ->whereIn('movimientos.tipo', [...$ventas, Movimiento::REPARACION])
            ->when($categoria !== '', fn ($q) => $q->where('productos.categoria', $categoria))
            ->groupBy('movimientos.producto_id', 'productos.nombre', 'productos.calidad')
            ->selectRaw('movimientos.producto_id as id, productos.nombre, productos.calidad')
            ->selectRaw('-SUM(CASE WHEN movimientos.tipo IN (?, ?, ?) THEN movimientos.cantidad ELSE 0 END) as mostrador', $ventas)
            ->selectRaw('-SUM(CASE WHEN movimientos.tipo = ? THEN movimientos.cantidad ELSE 0 END) as reparaciones', [Movimiento::REPARACION])
            ->get()
            ->map(fn ($f) => ['id' => $f->id, 'nombre' => $f->nombre, 'calidad' => (string) $f->calidad,
                'mostrador' => (int) $f->mostrador, 'reparaciones' => (int) $f->reparaciones,
                'total' => (int) $f->mostrador + (int) $f->reparaciones])
            ->filter(fn ($f) => $f['total'] > 0)
            ->sortByDesc('total')->take(10)->values();

        return response()->json(['dias' => $dias, 'categoria' => $categoria, 'productos' => $filas]);
    }

    /**
     * Piezas que ya llegaron a su mínimo en esta sucursal, con cuántas pedir para quedar en el doble del mínimo.
     *
     * @return \Illuminate\Support\Collection<int, array>
     */
    private function porResurtir()
    {
        return Producto::with('existencia')->where('minimo', '>', 0)->orderBy('categoria')->orderBy('nombre')->get()
            ->map(function (Producto $p) {
                $hay = $p->existencia->cantidad ?? 0;

                return ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre, 'calidad' => $p->calidad, 'marca' => $p->marca,
                    'modelos' => $p->modelos, 'categoria' => $p->categoria, 'hay' => $hay, 'minimo' => $p->minimo,
                    'pedir' => max(1, $p->minimo * 2 - $hay), 'costo' => (float) $p->costo];
            })
            ->filter(fn ($p) => $p['hay'] <= $p['minimo'])->values();
    }

    /** Lista para resurtir, con el mensaje listo para mandar por WhatsApp (al proveedor o al dueño). */
    public function resurtir(Request $r)
    {
        $lista = $this->porResurtir();
        $sucursal = Sucursal::actual();
        $lineas = $lista->map(fn ($p) => '• '.$p['nombre'].($p['calidad'] !== '' ? " ({$p['calidad']})" : '')
            ."\n   Pedir: *{$p['pedir']}*  (hay {$p['hay']}, mínimo {$p['minimo']})");
        $texto = "*Lista para resurtir*\n".trim(($r->user()->taller->nombre ?? '').' · '.($sucursal->nombre ?? ''), ' ·')
            .' · '.now()->format('d/m/Y')."\n\n".$lineas->implode("\n")
            ."\n\nTotal: {$lista->count()} producto".($lista->count() === 1 ? '' : 's').', '.$lista->sum('pedir').' piezas.';

        return response()->json(['productos' => $lista, 'texto' => $texto,
            'costo_estimado' => round($lista->sum(fn ($p) => $p['pedir'] * $p['costo']), 2)]);
    }

    public function exportarResurtir()
    {
        $lista = $this->porResurtir();

        return response()->streamDownload(function () use ($lista) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // para que Excel lea bien los acentos
            fputcsv($out, ['Código', 'Producto', 'Calidad', 'Marca', 'Modelos compatibles', 'Categoría', 'Existencia', 'Mínimo', 'Pedir', 'Costo unitario', 'Costo estimado']);
            foreach ($lista as $p) {
                fputcsv($out, [$p['codigo'], $p['nombre'], $p['calidad'], $p['marca'], $p['modelos'], $p['categoria'], $p['hay'], $p['minimo'],
                    $p['pedir'], number_format($p['costo'], 2, '.', ''), number_format($p['pedir'] * $p['costo'], 2, '.', '')]);
            }
            fclose($out);
        }, 'resurtir_'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function kardex(Producto $producto)
    {
        return response()->json([
            'producto' => $producto->load('existencia')->toArray() + ['hay' => $producto->existencia->cantidad ?? 0],
            'movimientos' => $producto->movimientos()->with('user:id,name')->latest('id')->paginate(100),
        ]);
    }
}
