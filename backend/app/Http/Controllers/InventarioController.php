<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Movimiento;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\VentaDetalle;
use App\Support\Autocontestador;
use App\Support\BuscadorPiezas;
use App\Support\Excel;
use App\Support\Inventario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class InventarioController extends Controller
{
    /** Costos y valor del inventario: solo el dueño (el mismo permiso que los costos de las reparaciones). */
    private function verCostos(): bool
    {
        return (bool) auth()->user()?->can('ordenes.ver_costos');
    }

    private function formato(Producto $p): array
    {
        return ['imagen_url' => $p->imagenUrl()] + ($this->verCostos() ? $p->toArray() : collect($p->toArray())->except('costo')->all());
    }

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

        if ($r->boolean('por_completar')) {
            $productos = $productos->where('por_completar', true);
        }

        $enOtras = Inventario::enOtras();

        return response()->json([
            'productos' => $productos->map(fn ($p) => $this->formato($p) + ['hay' => $p->existencia->cantidad ?? 0, 'en_otras' => $enOtras[$p->id] ?? 0])->values(),
            'categorias' => Producto::query()->distinct()->orderBy('categoria')->pluck('categoria')->filter()->merge(Producto::CATEGORIAS)->unique()->values(),
            'sucursales' => Sucursal::where('id', '!=', Sucursal::actualId())->orderBy('es_almacen')->orderBy('nombre')->get(['id', 'nombre', 'es_almacen']),
            ...($this->verCostos() ? ['valor' => $productos->sum(fn ($p) => ($p->existencia->cantidad ?? 0) * (float) $p->costo)] : []),
            'por_completar' => Producto::where('por_completar', true)->count(),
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
        return response()->json($this->formato($inventario));
    }

    protected function validar(Request $r, bool $conCosto = true): array
    {
        return $r->validate([
            'codigo' => ['nullable', 'string', 'max:60'],
            'nombre' => ['required', 'string', 'max:255'],
            'categoria' => ['nullable', 'string', 'max:100'],
            'departamento' => ['nullable', 'string', 'max:100'],
            'marca' => ['nullable', 'string', 'max:60'],
            'calidad' => ['nullable', 'string', 'max:40'],
            'modelos' => ['nullable', 'string', 'max:500'],
            'costo' => [$conCosto ? 'nullable' : 'exclude', 'numeric', 'min:0'],
            'precio' => ['required', 'numeric', 'min:0'],
            'precio_locatario' => ['nullable', 'numeric', 'min:0'],
            'minimo' => ['required', 'integer', 'min:0'],
            'maximo' => ['nullable', 'integer', 'min:0'],
            'existencia_inicial' => ['nullable', 'integer', 'min:0'],
        ]);
    }

    private function campos(array $d): array
    {
        return [
            'codigo' => trim($d['codigo'] ?? ''), 'nombre' => trim($d['nombre']), 'categoria' => trim($d['categoria'] ?? ''),
            'departamento' => trim($d['departamento'] ?? ''),
            'marca' => trim($d['marca'] ?? ''), 'modelos' => trim($d['modelos'] ?? ''), 'calidad' => trim($d['calidad'] ?? ''),
            ...(isset($d['costo']) ? ['costo' => $d['costo']] : []), 'precio' => $d['precio'], 'precio_locatario' => $d['precio_locatario'] ?? null, 'minimo' => $d['minimo'],
            'maximo' => (int) ($d['maximo'] ?? 0),
        ];
    }

    private function revisarCodigo(?string $codigo, ?int $menos = null): void
    {
        if ($otro = Producto::conCodigo($codigo, $menos)) {
            throw ValidationException::withMessages(['codigo' => "Ese código ya lo tiene «{$otro->nombre}». Cada producto lleva el suyo."]);
        }
    }

    /** Qué producto tiene ya ese código (para avisar mientras se captura). */
    public function codigo(Request $r)
    {
        $d = $r->validate(['codigo' => ['nullable', 'string', 'max:60'], 'menos' => ['nullable', 'integer']]);

        return response()->json(['producto' => Producto::conCodigo($d['codigo'] ?? '', $d['menos'] ?? null)?->only(['id', 'nombre'])]);
    }

    public function store(Request $r)
    {
        $d = $this->validar($r);
        $this->revisarCodigo($d['codigo'] ?? '');
        // sin costo: se guarda y queda "por completar" para que el dueño se lo ponga después
        $sinCosto = ! isset($d['costo']) || (! $this->verCostos() && (float) $d['costo'] == 0);
        $p = Producto::create(['costo' => 0, ...$this->campos($d), 'por_completar' => $sinCosto]);
        if (($d['existencia_inicial'] ?? 0) > 0) {
            Inventario::ajuste($p, (int) $d['existencia_inicial'], 'Existencia inicial');
        }

        return response()->json(['message' => "Producto {$p->nombre} agregado.", 'producto' => $this->formato($p)], 201);
    }

    public function update(Request $r, Producto $inventario)
    {
        // quien no ve el costo edita lo demás, y el costo se queda como estaba
        $campos = $this->campos($this->validar($r, $this->verCostos()));
        // los que ya estaban repetidos se pueden seguir editando; lo que no se puede es poner uno que ya tiene otro
        if (Producto::claveCodigo($campos['codigo']) !== Producto::claveCodigo($inventario->codigo)) {
            $this->revisarCodigo($campos['codigo'], $inventario->id);
        }
        if ($inventario->por_completar && isset($campos['costo'])) {
            $campos['por_completar'] = false;
            // lo que se vendió antes de saber el costo ya puede calcular su ganancia
            VentaDetalle::where('producto_id', $inventario->id)->where('costo', 0)->update(['costo' => $campos['costo']]);
        }
        $antes = $inventario->only(['precio', 'precio_locatario', 'costo']);
        $inventario->update($campos);
        $this->anotarPrecios($inventario, $antes);

        return response()->json(['message' => 'Producto actualizado.', 'producto' => $this->formato($inventario)]);
    }

    /** Pone o cambia la imagen del producto (la web y la app ya la mandan reducida). */
    public function ponerImagen(Request $r, Producto $producto)
    {
        $r->validate(['archivo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        // quien solo da de alta le pone imagen al producto nuevo, pero no cambia la que ya tiene
        abort_if($producto->imagen && ! $r->user()->can('inventario.editar'), 403, 'No tienes permiso para cambiar la imagen de este producto.');

        $anterior = $producto->imagen;
        $producto->forceFill(['imagen' => $r->file('archivo')->store('productos/'.now()->format('Y/m'), 'public')])->save();
        if ($anterior) {
            Storage::disk('public')->delete($anterior);
        }

        return response()->json(['message' => 'Imagen guardada.', 'imagen_url' => $producto->imagenUrl()]);
    }

    public function quitarImagen(Producto $producto)
    {
        $anterior = $producto->imagen;
        $producto->forceFill(['imagen' => null])->save();
        if ($anterior) {
            Storage::disk('public')->delete($anterior);
        }

        return response()->json(['message' => 'Imagen eliminada.', 'imagen_url' => null]);
    }

    /**
     * Cambios de precio o costo a la bitácora. El costo va aparte y sin cifras en el texto:
     * las cifras quedan en los datos y solo se muestran a quien ve costos.
     */
    private function anotarPrecios(Producto $p, array $antes): void
    {
        $texto = fn ($v) => $v === null ? 'sin precio' : dinero((float) $v);
        $cambios = [];
        foreach (['precio' => 'precio', 'precio_locatario' => 'precio de locatario'] as $campo => $nombre) {
            if ((string) $antes[$campo] !== (string) $p->{$campo}) {
                $cambios[] = "{$nombre} {$texto($antes[$campo])} → {$texto($p->{$campo})}";
            }
        }
        if ($cambios) {
            Bitacora::registrar('precio', "Cambió el {$this->unir($cambios)} de {$p->nombre}.", ['producto_id' => $p->id]);
        }
        if ((float) $antes['costo'] !== (float) $p->costo) {
            Bitacora::registrar('precio', "Cambió el costo de {$p->nombre}.",
                ['producto_id' => $p->id, 'costo_antes' => (float) $antes['costo'], 'costo_despues' => (float) $p->costo]);
        }
    }

    private function unir(array $partes): string
    {
        return count($partes) > 1 ? implode(', ', array_slice($partes, 0, -1)).' y el '.end($partes) : $partes[0];
    }

    public function destroy(Producto $inventario)
    {
        Bitacora::registrar('borrado', "Borró el producto {$inventario->nombre}".($inventario->codigo ? " ({$inventario->codigo})" : '')
            .' del catálogo, con sus existencias en todas las sucursales.', ['producto_id' => $inventario->id]);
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

    /** En qué otras sucursales y almacenes hay este producto, y cuántas piezas. */
    public function dondeHay(Producto $producto)
    {
        return response()->json(['producto' => $producto->only(['id', 'nombre']), 'lugares' => Inventario::dondeHay($producto)]);
    }

    /** Trae piezas de otra sucursal o almacén a la sucursal en la que se está trabajando (queda como traspaso). */
    public function traer(Request $r, Producto $producto)
    {
        $d = $r->validate([
            'origen' => ['required', 'integer'],
            'piezas' => ['required', 'integer', 'min:1', 'max:100000'],
            'nota' => ['nullable', 'string', 'max:200'],
        ]);
        $origen = Sucursal::find($d['origen']); // solo sucursales del mismo taller
        if (! $origen) {
            return response()->json(['message' => 'Esa sucursal no existe.'], 422);
        }
        try {
            Inventario::traer($producto, (int) $d['piezas'], $origen, trim($d['nota'] ?? ''));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $aqui = Sucursal::actual();

        return response()->json([
            'message' => "Se trajeron {$d['piezas']} x {$producto->nombre} de {$origen->nombre} a {$aqui->nombre}.",
            'hay' => (int) ($producto->existencia()->value('cantidad') ?? 0),
        ]);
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
     * Piezas que ya llegaron a su mínimo en esta sucursal, con cuántas pedir para llegar al máximo
     * (si no tiene máximo, para quedar en el doble del mínimo).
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
                    'pedir' => max(1, ($p->maximo > $p->minimo ? $p->maximo : $p->minimo * 2) - $hay), 'costo' => (float) $p->costo];
            })
            ->filter(fn ($p) => $p['hay'] <= $p['minimo'])->values();
    }

    /** Lista para resurtir, con el mensaje listo para mandar por WhatsApp (al proveedor o al dueño). */
    public function resurtir(Request $r)
    {
        $lista = $this->porResurtir();
        // solo la pieza y cuántas pedir, listo para el proveedor
        $texto = $lista->map(fn ($p) => '• '.$p['nombre'].($p['calidad'] !== '' ? " ({$p['calidad']})" : '')." — *{$p['pedir']}*")
            ->implode("\n");

        return response()->json($this->verCostos()
            ? ['productos' => $lista, 'texto' => $texto, 'costo_estimado' => round($lista->sum(fn ($p) => $p['pedir'] * $p['costo']), 2)]
            : ['productos' => $lista->map(fn ($p) => collect($p)->except('costo')), 'texto' => $texto]);
    }

    public function exportarResurtir()
    {
        $lista = $this->porResurtir();

        $filas = [['Código', 'Producto', 'Calidad', 'Marca', 'Modelos compatibles', 'Categoría', 'Existencia', 'Mínimo', 'Pedir', 'Costo unitario', 'Costo estimado']];
        foreach ($lista as $p) {
            $filas[] = [$p['codigo'], $p['nombre'], $p['calidad'], $p['marca'], $p['modelos'], $p['categoria'], $p['hay'], $p['minimo'],
                $p['pedir'], round($p['costo'], 2), round($p['pedir'] * $p['costo'], 2)];
        }
        $filas[] = [];
        $filas[] = ['', 'Total', '', '', '', '', '', '', $lista->sum('pedir'), '', round($lista->sum(fn ($p) => $p['pedir'] * $p['costo']), 2)];
        if (! $this->verCostos()) {
            $filas = array_map(fn ($f) => array_slice($f, 0, 9), $filas); // sin las dos columnas de costo
        }

        return Excel::descargar(Excel::nombre('resurtir'), [['nombre' => 'Para resurtir', 'filas' => $filas, 'negritas' => [0, count($filas) - 1]]]);
    }

    public function kardex(Producto $producto)
    {
        return response()->json([
            'producto' => $this->formato($producto->load('existencia')) + ['hay' => $producto->existencia->cantidad ?? 0],
            // el importe de una entrada o de una refacción es su costo
            'movimientos' => $producto->movimientos()->with('user:id,name')->latest('id')->paginate(100)
                ->through(fn (Movimiento $m) => $this->verCostos() || ! in_array($m->tipo, [Movimiento::ENTRADA, Movimiento::REPARACION], true)
                    ? $m : $m->setAttribute('importe', 0)),
        ]);
    }
}
