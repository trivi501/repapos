<?php

namespace App\Support;

use App\Models\Producto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Importa el inventario desde un Excel o CSV (por ejemplo el que exporta otro punto de venta:
 * Código, Producto, P. Costo, P. Venta, P. Mayoreo, Existencia, Inv. Mínimo, Inv. Máximo, Departamento).
 *
 * Primero se analiza (vista previa): cada renglón es nuevo, actualiza un producto que ya existe
 * (mismo código, o mismo nombre si alguno de los dos no tiene código), no cambia nada o tiene errores.
 * Al confirmar se vuelve a analizar el mismo archivo y se guardan solo los renglones sin errores.
 * La existencia se deja en lo que dice el archivo, en la sucursal actual, como ajuste en el kárdex.
 */
class ImportadorInventario
{
    /** Encabezados que se reconocen (sin acentos, minúsculas, solo letras y espacios). */
    private const COLUMNAS = [
        'codigo' => ['codigo', 'clave', 'sku', 'codigo de barras'],
        'nombre' => ['producto', 'nombre', 'descripcion', 'articulo'],
        'costo' => ['p costo', 'precio costo', 'precio de costo', 'costo'],
        'precio' => ['p venta', 'precio venta', 'precio de venta', 'precio', 'precio cliente', 'precio cliente final', 'precio publico'],
        'precio_locatario' => ['p mayoreo', 'precio mayoreo', 'precio de mayoreo', 'mayoreo', 'precio locatario'],
        'existencia' => ['existencia', 'existencias', 'cantidad', 'stock', 'piezas', 'inventario'],
        'minimo' => ['inv minimo', 'minimo', 'inventario minimo', 'stock minimo'],
        'maximo' => ['inv maximo', 'maximo', 'inventario maximo', 'stock maximo'],
        'departamento' => ['departamento', 'depto'],
        'categoria' => ['categoria'],
        'marca' => ['marca'],
        'calidad' => ['calidad'],
        'modelos' => ['modelos', 'modelos compatibles', 'compatibles'],
    ];

    private const NOMBRES = [
        'codigo' => 'Código', 'nombre' => 'Nombre', 'categoria' => 'Categoría', 'departamento' => 'Departamento', 'marca' => 'Marca',
        'calidad' => 'Calidad', 'modelos' => 'Modelos', 'costo' => 'Costo', 'precio' => 'Precio cliente', 'precio_locatario' => 'Precio locatario',
        'minimo' => 'Mínimo', 'maximo' => 'Máximo',
    ];

    /** Primera palabra del nombre (o del departamento) => marca. */
    private const MARCAS = [
        'iphone' => 'iPhone', 'samsung' => 'Samsung', 'moto' => 'Motorola', 'motorola' => 'Motorola', 'huawei' => 'Huawei',
        'honor' => 'Honor', 'honorx6' => 'Honor', 'oppo' => 'Oppo', 'vivo' => 'Vivo', 'viv0' => 'Vivo', 'redmi' => 'Redmi', 'poco' => 'Poco',
        'xiaomi' => 'Xiaomi', 'zte' => 'ZTE', 'lg' => 'LG', 'realme' => 'Realme', 'nokia' => 'Nokia', 'tcl' => 'TCL',
        'alcatel' => 'Alcatel', 'infinix' => 'Infinix', 'tecno' => 'Tecno', 'pixel' => 'Google Pixel', 'iphine' => 'iPhone',
    ];

    /** @var array<string, int> campo => índice de columna */
    private array $mapa = [];

    /** @var array<int, string> encabezados que no se usan */
    private array $ignoradas = [];

    /**
     * @param  array<int, array<int, string>>  $renglones  número de renglón => celdas (de LectorHojas)
     * @return array{columnas: array, ignoradas: array, filas: array, resumen: array}
     */
    public function analizar(array $renglones, string $categoria = 'Pantallas'): array
    {
        [$filaEncabezado, $encabezados] = $this->encabezados($renglones);
        $categoria = trim($categoria);

        $productos = Producto::with('existencia')->get();
        $porCodigo = [];
        $porNombre = [];
        foreach ($productos as $p) {
            if (($c = $this->clave($p->codigo)) !== '') {
                $porCodigo[$c] ??= $p;
            }
            $porNombre[$this->clave($p->nombre)] ??= $p;
        }

        $filas = [];
        $vistos = [];
        foreach ($renglones as $num => $celdas) {
            if ($num <= $filaEncabezado) {
                continue;
            }
            $filas[] = $this->fila($num, $celdas, $categoria, $porCodigo, $porNombre, $vistos);
        }
        if (! $filas) {
            throw new RuntimeException('El archivo no trae productos debajo de los encabezados.');
        }

        $validas = array_filter($filas, fn ($f) => $f['accion'] !== 'error');

        return [
            'columnas' => array_map(fn ($campo, $i) => ['campo' => $campo, 'encabezado' => $encabezados[$i]], array_keys($this->mapa), $this->mapa),
            'ignoradas' => array_values($this->ignoradas),
            'filas' => $filas,
            'resumen' => [
                'total' => count($filas),
                'nuevos' => count(array_filter($filas, fn ($f) => $f['accion'] === 'nuevo')),
                'actualizar' => count(array_filter($filas, fn ($f) => $f['accion'] === 'actualizar')),
                'iguales' => count(array_filter($filas, fn ($f) => $f['accion'] === 'igual')),
                'errores' => count($filas) - count($validas),
                'avisos' => count(array_filter($filas, fn ($f) => $f['avisos'])),
                'piezas' => array_sum(array_map(fn ($f) => $f['datos']['existencia'] ?? 0, $validas)),
                'valor' => round(array_sum(array_map(fn ($f) => ($f['datos']['existencia'] ?? 0) * ($f['datos']['costo'] ?? 0), $validas)), 2),
            ],
        ];
    }

    /**
     * Guarda los renglones sin errores. Todo va en una transacción.
     *
     * @return array{nuevos: int, actualizados: int, iguales: int, omitidos: int, piezas: int, valor: float}
     */
    public function importar(array $renglones, string $categoria = 'Pantallas'): array
    {
        return DB::transaction(function () use ($renglones, $categoria) {
            $analisis = $this->analizar($renglones, $categoria);
            $cuenta = ['nuevos' => 0, 'actualizados' => 0, 'iguales' => 0, 'omitidos' => 0];
            foreach ($analisis['filas'] as $f) {
                if ($f['accion'] === 'error') {
                    $cuenta['omitidos']++;
                    continue;
                }
                $d = $f['datos'];
                $campos = array_intersect_key($d, array_flip(array_keys(self::NOMBRES)));
                if ($f['accion'] === 'nuevo') {
                    $p = Producto::create($campos);
                    $cuenta['nuevos']++;
                } else {
                    $p = Producto::findOrFail($f['producto_id']);
                    $p->update($campos);
                    $cuenta[$f['accion'] === 'igual' ? 'iguales' : 'actualizados']++;
                }
                if (array_key_exists('existencia', $d)) {
                    Inventario::ajuste($p, $d['existencia'], 'Importación desde Excel');
                }
            }

            return $cuenta + ['piezas' => $analisis['resumen']['piezas'], 'valor' => $analisis['resumen']['valor']];
        });
    }

    /** Busca el renglón de encabezados (el primero que tenga la columna del nombre) y arma el mapa de columnas. */
    private function encabezados(array $renglones): array
    {
        foreach (array_slice($renglones, 0, 10, true) as $num => $celdas) {
            $mapa = [];
            $ignoradas = [];
            foreach ($celdas as $i => $texto) {
                $norm = $this->normalizar($texto);
                if ($norm === '') {
                    continue;
                }
                $campo = null;
                foreach (self::COLUMNAS as $c => $alias) {
                    if (in_array($norm, $alias, true) && ! isset($mapa[$c])) {
                        $campo = $c;
                        break;
                    }
                }
                $campo ? $mapa[$campo] = $i : $ignoradas[] = $texto;
            }
            if (isset($mapa['nombre'])) {
                $this->mapa = $mapa;
                $this->ignoradas = $ignoradas;

                return [$num, $celdas];
            }
        }

        throw new RuntimeException('No se encontró la columna del nombre del producto. El primer renglón debe tener encabezados como "Código", "Producto", "P. Costo", "P. Venta", "Existencia".');
    }

    private function fila(int $num, array $celdas, string $categoria, array $porCodigo, array $porNombre, array &$vistos): array
    {
        $errores = [];
        $avisos = [];
        $texto = fn (string $campo, int $max) => isset($this->mapa[$campo]) ? Str::limit(trim($celdas[$this->mapa[$campo]] ?? ''), $max, '') : null;

        $d = ['nombre' => $texto('nombre', 255) ?? ''];
        foreach (['codigo' => 60, 'departamento' => 100, 'categoria' => 100, 'marca' => 60, 'calidad' => 40, 'modelos' => 500] as $campo => $max) {
            if (($v = $texto($campo, $max)) !== null) {
                $d[$campo] = $v;
            }
        }
        if (isset($d['departamento']) && preg_match('/^-?\s*sin departamento\s*-?$/i', $d['departamento'])) {
            $d['departamento'] = '';
        }
        if ($d['nombre'] === '') {
            $errores[] = 'Falta el nombre del producto.';
        }

        foreach (['costo', 'precio', 'precio_locatario'] as $campo) {
            if (! isset($this->mapa[$campo])) {
                continue;
            }
            $n = $this->numero($celdas[$this->mapa[$campo]] ?? '');
            if ($n === false || ($n !== null && $n < 0)) {
                $errores[] = self::NOMBRES[$campo] . ' no es un importe válido: "' . ($celdas[$this->mapa[$campo]] ?? '') . '".';
                continue;
            }
            // en mayoreo, 0 o vacío = mismo precio que al cliente final
            $d[$campo] = $campo === 'precio_locatario' ? ($n ? round($n, 2) : null) : round($n ?? 0, 2);
        }
        foreach (['existencia', 'minimo', 'maximo'] as $campo) {
            if (! isset($this->mapa[$campo])) {
                continue;
            }
            $original = $celdas[$this->mapa[$campo]] ?? '';
            $n = $this->numero($original);
            if ($n === false || ($n !== null && ($n < 0 || floor($n) != $n))) {
                $errores[] = ($campo === 'existencia' ? 'Existencia' : self::NOMBRES[$campo]) . " debe ser un número entero de piezas, sin negativos: \"{$original}\".";
                continue;
            }
            $d[$campo] = (int) ($n ?? 0);
        }

        // ¿ya existe? por código; si no hay código (en el archivo o en el producto), por nombre
        $codigo = $this->clave($d['codigo'] ?? '');
        $nombre = $this->clave($d['nombre']);
        $producto = $codigo !== '' ? ($porCodigo[$codigo] ?? null) : null;
        if (! $producto && $nombre !== '' && isset($porNombre[$nombre]) && ($codigo === '' || $this->clave($porNombre[$nombre]->codigo) === '')) {
            $producto = $porNombre[$nombre];
        }

        $llave = $codigo !== '' ? "c:{$codigo}" : "n:{$nombre}";
        if ($nombre !== '' && isset($vistos[$llave])) {
            $errores[] = ($codigo !== '' ? 'El código' : 'El producto') . " está repetido en el archivo (renglón {$vistos[$llave]}).";
        } elseif ($nombre !== '') {
            $vistos[$llave] = $num;
        }
        if ($producto && isset($vistos["p:{$producto->id}"])) {
            $errores[] = "Otro renglón ({$vistos["p:{$producto->id}"]}) ya actualiza el producto {$producto->nombre}.";
        } elseif ($producto) {
            $vistos["p:{$producto->id}"] = $num;
        }

        // lo que no trae el archivo se completa solo en productos nuevos o donde está vacío
        if (! isset($d['categoria']) && (! $producto || $producto->categoria === '') && $categoria !== '') {
            $d['categoria'] = $categoria;
        }
        if (! isset($d['calidad']) && (! $producto || $producto->calidad === '') && ($c = $this->calidad($d['nombre'])) !== '') {
            $d['calidad'] = $c;
        }
        if (! isset($d['marca']) && (! $producto || $producto->marca === '') && ($m = $this->marca($d['nombre'], $d['departamento'] ?? '')) !== '') {
            $d['marca'] = $m;
        }

        if (isset($d['costo'], $d['precio']) && $d['precio'] > 0) {
            if ($d['precio'] < $d['costo']) {
                $avisos[] = 'El precio es menor que el costo.';
            } elseif ($d['costo'] > 0 && $d['precio'] > $d['costo'] * 5) {
                $avisos[] = 'El precio es más de 5 veces el costo: revisa que esté bien escrito.';
            }
        }
        if (($d['maximo'] ?? 0) > 0 && ($d['minimo'] ?? 0) > $d['maximo']) {
            $avisos[] = 'El mínimo es mayor que el máximo.';
        }

        $cambios = [];
        if ($producto && ! $errores) {
            foreach (array_intersect_key($d, self::NOMBRES) as $campo => $nuevo) {
                $antes = $producto->{$campo};
                $igual = in_array($campo, ['costo', 'precio', 'precio_locatario'], true)
                    ? ($antes === null ? $nuevo === null : $nuevo !== null && abs((float) $antes - $nuevo) < 0.005)
                    : (string) $antes === (string) $nuevo;
                // el costo anterior solo lo ve el dueño
                if (! $igual && $campo === 'costo' && ! auth()->user()?->can('ordenes.ver_costos')) {
                    $antes = 'no visible';
                }
                if (! $igual) {
                    $cambios[] = ['campo' => self::NOMBRES[$campo], 'antes' => $antes, 'despues' => $nuevo];
                }
            }
            $hay = $producto->existencia->cantidad ?? 0;
            if (array_key_exists('existencia', $d) && $hay !== $d['existencia']) {
                $cambios[] = ['campo' => 'Existencia', 'antes' => $hay, 'despues' => $d['existencia']];
            }
        }

        return [
            'renglon' => $num,
            'accion' => $errores ? 'error' : (! $producto ? 'nuevo' : ($cambios ? 'actualizar' : 'igual')),
            'producto_id' => $producto?->id,
            'producto' => $producto ? ['codigo' => $producto->codigo, 'nombre' => $producto->nombre] : null,
            'datos' => $d,
            'cambios' => $cambios,
            'errores' => $errores,
            'avisos' => $avisos,
        ];
    }

    /** "$1,086.00" => 1086.0; vacío => null; no es número => false */
    private function numero(string $texto): float|false|null
    {
        $t = str_replace(['$', ',', ' ', "\u{00A0}", 'MXN', 'mxn'], '', trim($texto));
        if ($t === '') {
            return null;
        }

        return is_numeric($t) ? (float) $t : false;
    }

    private function calidad(string $nombre): string
    {
        $n = ' ' . $this->normalizar($nombre) . ' ';
        foreach ([' oled ' => 'OLED', ' incell ' => 'Incell', ' tft ' => 'TFT', ' original ' => 'Original', ' orig ' => 'Original'] as $palabra => $calidad) {
            if (str_contains($n, $palabra)) {
                return $calidad;
            }
        }

        return '';
    }

    private function marca(string $nombre, string $departamento): string
    {
        $primera = explode(' ', $this->normalizar($nombre))[0] ?? '';
        if (isset(self::MARCAS[$primera])) {
            return self::MARCAS[$primera];
        }
        // departamento de una sola marca ("4 iphone"), sin el número de orden
        $depto = explode(' ', trim(preg_replace('/^\d+\s*/', '', $this->normalizar($departamento))));

        return count($depto) === 1 ? (self::MARCAS[$depto[0]] ?? '') : '';
    }

    private function normalizar(string $texto): string
    {
        $t = Str::lower(Str::ascii($texto));
        $t = preg_replace('/[^a-z0-9]+/', ' ', $t);

        return trim(preg_replace('/\s+/', ' ', $t));
    }

    private function clave(?string $texto): string
    {
        return Str::lower(preg_replace('/\s+/', ' ', trim((string) $texto)));
    }
}
