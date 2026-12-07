<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Búsqueda aproximada de piezas, como la haría alguien del mostrador:
 * - "MOTOROLA G54", "moto g54", "motog54" y "Moto G 54" son lo mismo (marcas con apodos: SAM/Galaxy, IP/iPhone...).
 * - No importan mayúsculas, acentos, espacios ni guiones, y tolera faltas de ortografía en las palabras
 *   ("pantaya", "motorrola", "bateira"), pero NO en los números: G54 y G84 son teléfonos distintos.
 * - Ordena de lo más parecido a lo menos. Si no viene un modelo ("¿tienen pantallas?"), lo marca como vago
 *   para pedirle el modelo al cliente.
 *
 * Trabaja sobre arreglos simples (id, codigo, nombre, categoria, marca, modelos) para poder probarla sin base de datos.
 */
class BuscadorPiezas
{
    /** Apodos y faltas comunes => marca. */
    public const MARCAS = [
        'motorola' => ['motorola', 'moto', 'mot', 'motorolla', 'motorla', 'lenovo moto'],
        'samsung' => ['samsung', 'sam', 'sansung', 'samsumg', 'samgung', 'samnsung', 'galaxy', 'sm'],
        'iphone' => ['iphone', 'ip', 'iph', 'apple', 'aifon', 'ifon', 'ifone', 'iphon', 'ifhone'],
        'xiaomi' => ['xiaomi', 'xiomi', 'xaomi', 'xiaomy', 'xiami'],
        'redmi' => ['redmi', 'remi', 'redmy'],
        'poco' => ['poco', 'pocophone'],
        'huawei' => ['huawei', 'huawey', 'huawai', 'hawei', 'huauei'],
        'honor' => ['honor'],
        'oppo' => ['oppo', 'opo'],
        'vivo' => ['vivo'],
        'realme' => ['realme', 'realmi', 'relme'],
        'lg' => ['lg'],
        'nokia' => ['nokia'],
        'zte' => ['zte', 'blade'],
        'tcl' => ['tcl'],
        'alcatel' => ['alcatel'],
        'lenovo' => ['lenovo'],
        'infinix' => ['infinix'],
        'tecno' => ['tecno', 'tecno spark'],
        'google' => ['google', 'pixel'],
    ];

    /** Submarcas que cuentan como la misma marca. */
    private const FAMILIA = ['redmi' => 'xiaomi', 'poco' => 'xiaomi'];

    /** Tipos de pieza (también se usan para las categorías del inventario). */
    public const PIEZAS = [
        'pantalla' => ['pantalla', 'pantallas', 'display', 'displey', 'lcd', 'modulo', 'modulos', 'touch', 'tactil', 'oled', 'incell', 'amoled', 'screen'],
        'bateria' => ['bateria', 'baterias', 'pila', 'pilas', 'battery'],
        'centrocarga' => ['centrocarga', 'centroscarga'],
        'tapa' => ['tapa', 'tapas', 'carcasa', 'carcaza', 'housing'],
        'camara' => ['camara', 'camaras', 'lente'],
        'mica' => ['mica', 'micas', 'templado', 'protector', 'hidrogel'],
        'funda' => ['funda', 'fundas', 'case'],
        'cargador' => ['cargador', 'cargadores', 'cable', 'cables'],
        'flex' => ['flex', 'flexor'],
        'bocina' => ['bocina', 'bocinas', 'altavoz', 'auricular'],
        'boton' => ['boton', 'botones'],
    ];

    /** Frases de varias palabras que significan una sola pieza. */
    private const FRASES = [
        '/\b(centro|centros|puerto|pin|conector|placa|flex|modulo) (de )?carga\b/' => 'centrocarga',
        '/\btapa trasera\b/' => 'tapa',
        '/\b(cristal|vidrio) templado\b/' => 'templado',
        '/\bback cover\b/' => 'tapa',
    ];

    /** Palabras de la plática que no dicen nada de la pieza. */
    private const RELLENO = [
        'hola', 'buenas', 'buenos', 'buen', 'dia', 'dias', 'tardes', 'noches', 'que', 'tal', 'oye', 'disculpa', 'disculpe',
        'tienen', 'tienes', 'tiene', 'tendra', 'tendran', 'tendras', 'hay', 'habra', 'manejan', 'manejas', 'venden', 'vendes',
        'busco', 'buscando', 'ocupo', 'necesito', 'quiero', 'queria', 'quisiera', 'me', 'te', 'le', 'lo', 'la', 'el', 'los', 'las',
        'un', 'una', 'unos', 'unas', 'de', 'del', 'al', 'a', 'para', 'por', 'con', 'en', 'y', 'o', 'u', 'si', 'no', 'mi', 'mis', 'su', 'tu',
        'es', 'son', 'esta', 'estan', 'cuanto', 'cuesta', 'cuestan', 'sale', 'precio', 'precios', 'costo', 'favor', 'porfa', 'porfavor', 'pf',
        'gracias', 'existencia', 'disponible', 'disponibles', 'stock', 'pieza', 'piezas', 'refaccion', 'refacciones', 'repuesto',
        'modelo', 'cel', 'celular', 'telefono', 'equipo', 'movil', 'marca', 'original', 'originales', 'generica', 'generico',
        'calidad', 'aaa', 'premium', 'compatible', 'nueva', 'nuevo', 'sin', 'marco', 'color', 'negro', 'negra', 'blanco', 'blanca',
        'azul', 'dorado', 'oro', 'plata', 'gris', 'verde', 'rojo', 'morado', 'rosa', 'version', '5g', '4g', 'lte', 'dual', 'sim',
        'otro', 'otros', 'accesorios', 'nada', 'ahi', 'alla', 'aqui', 'ver', 'saber', 'pregunta', 'preguntar', 'info', 'informacion',
    ];

    /** @var array<int, array> */
    private array $indice = [];

    /** @var array<string, string> palabra conocida => canónica (para corregir faltas de ortografía) */
    private array $diccionario = [];

    /** @param iterable<array{id:int, codigo?:string, nombre:string, categoria?:string, marca?:string, modelos?:string}> $productos */
    public function __construct(iterable $productos)
    {
        foreach (self::MARCAS as $marca => $apodos) {
            foreach ($apodos as $a) {
                if (! str_contains($a, ' ')) {
                    $this->diccionario[$a] = $marca;
                }
            }
        }
        foreach (self::PIEZAS as $pieza => $palabras) {
            foreach ($palabras as $p) {
                $this->diccionario[$p] = $pieza;
            }
        }
        foreach ($productos as $p) {
            $this->indice[] = $this->indexar($p);
        }
    }

    // ------------------------------------------------------------------ texto

    /** minúsculas, sin acentos ni signos, un espacio entre palabras; separa "motog54" en "moto g54". */
    public static function normalizar(string $texto): string
    {
        $t = Str::ascii(mb_strtolower($texto));
        $t = preg_replace('/[^a-z0-9]+/', ' ', $t);
        $t = trim(preg_replace('/\s+/', ' ', $t));
        foreach (self::FRASES as $patron => $cambio) {
            $t = preg_replace($patron, $cambio, $t);
        }
        // "motog54", "iphone13", "samsunga32", "ip13": marca pegada al modelo
        $t = preg_replace_callback('/\b[a-z]+[0-9][a-z0-9]*\b/', fn ($m) => static::despegarMarca($m[0]), $t);
        // "g 54" => "g54", "a 32" => "a32" (una o dos letras sueltas antes del número)
        $t = preg_replace_callback('/\b([a-z]{1,2}) ([0-9]{1,4}[a-z]?)\b/', fn ($m) => in_array($m[1], ['ip', 'lg', 'y', 'o', 'u', 'de', 'el', 'la', 'en', 'mi', 'tu', 'si', 'no', 'al', 'es', 'me', 'te', 'le', 'lo'], true) ? $m[0] : $m[1].$m[2], $t);

        return $t;
    }

    private static function despegarMarca(string $token): string
    {
        static $apodos = null;
        if ($apodos === null) {
            $apodos = array_merge(...array_values(self::MARCAS));
            $apodos = array_filter($apodos, fn ($a) => ! str_contains($a, ' ') && strlen($a) >= 2 && $a !== 'sm');
            usort($apodos, fn ($a, $b) => strlen($b) <=> strlen($a));
        }
        foreach ($apodos as $a) {
            if (str_starts_with($token, $a) && strlen($token) > strlen($a)) {
                $resto = substr($token, strlen($a));
                // con apodos de 2 letras ("ip") solo si sigue un número, para no partir otras palabras
                if (strlen($a) >= 4 || ctype_digit($resto[0])) {
                    return $a.' '.$resto;
                }
            }
        }

        return $token;
    }

    /** Cambia cada palabra por su forma canónica (marca o pieza), corrigiendo faltas en palabras sin números. */
    private function canonica(string $palabra): string
    {
        if (isset($this->diccionario[$palabra])) {
            return $this->diccionario[$palabra];
        }
        if (preg_match('/[0-9]/', $palabra) || strlen($palabra) < 4 || in_array($palabra, self::RELLENO, true)) {
            return $palabra;
        }
        $mejor = null;
        $distancia = strlen($palabra) >= 7 ? 2 : 1;
        foreach ($this->diccionario as $conocida => $canonica) {
            if (strlen($conocida) < 4) {
                continue;
            }
            $d = levenshtein($palabra, $conocida);
            if ($d <= $distancia && ($mejor === null || $d < $mejor[0])) {
                $mejor = [$d, $canonica];
            }
        }

        return $mejor[1] ?? $palabra;
    }

    /**
     * Separa un texto en marca, pieza y modelo.
     *
     * @return array{marcas: string[], piezas: string[], modelo: string[]}
     */
    private function analizar(string $texto): array
    {
        $r = ['marcas' => [], 'piezas' => [], 'modelo' => []];
        foreach (explode(' ', static::normalizar($texto)) as $palabra) {
            if ($palabra === '' || in_array($palabra, self::RELLENO, true)) {
                continue;
            }
            $c = $this->canonica($palabra);
            if (isset(self::MARCAS[$c])) {
                $r['marcas'][] = $c;
            } elseif (isset(self::PIEZAS[$c])) {
                $r['piezas'][] = $c;
            } elseif (! in_array($c, self::RELLENO, true) && ! static::rellenoConFalta($c)) {
                $r['modelo'][] = $c;
            }
        }
        $r['marcas'] = array_values(array_unique($r['marcas']));
        $r['piezas'] = array_values(array_unique($r['piezas']));

        return $r;
    }

    /** "tiernes", "tienenn", "nesecito": palabras de la plática con una falta. */
    private static function rellenoConFalta(string $palabra): bool
    {
        if (strlen($palabra) < 5 || preg_match('/[0-9]/', $palabra)) {
            return false;
        }
        foreach (self::RELLENO as $r) {
            if (strlen($r) >= 5 && levenshtein($palabra, $r) <= 1) {
                return true;
            }
        }

        return false;
    }

    /** ¿La palabra que pidieron viene en el nombre de la pieza? Números exactos; en letras, plurales y una falta. */
    private static function palabraEn(string $w, array $item): bool
    {
        if (preg_match('/[0-9]/', $w)) {
            return in_array($w, $item['palabras'], true);
        }
        foreach ($item['palabras'] as $p) {
            if ($p === $w || preg_replace('/(es|s)$/', '', $w) === $p || preg_replace('/(es|s)$/', '', $p) === $w
                || (strlen($w) >= 5 && ! preg_match('/[0-9]/', $p) && levenshtein($w, $p) <= 1)) {
                return true;
            }
        }

        // "gamesir" contra "game sir"
        return strlen($w) >= 4 && str_contains($item['junto'], $w);
    }

    private static function familia(string $marca): string
    {
        return self::FAMILIA[$marca] ?? $marca;
    }

    // ------------------------------------------------------------------ índice

    private function indexar(array $p): array
    {
        $nombre = $this->analizar($p['nombre'] ?? '');
        $marcas = $nombre['marcas'];
        $frases = [];
        if ($nombre['modelo']) {
            $frases[] = $nombre['modelo'];
        }
        foreach (preg_split('/[,;\/|\n]+/', (string) ($p['modelos'] ?? '')) as $m) {
            $a = $this->analizar($m);
            $marcas = array_merge($marcas, $a['marcas']);
            if ($a['modelo']) {
                $frases[] = $a['modelo'];
            }
        }
        $marca = trim((string) ($p['marca'] ?? ''));
        if ($marca !== '') {
            $marcas = array_merge($marcas, $this->analizar($marca)['marcas']);
        }
        $piezas = $nombre['piezas'];
        if (! $piezas && ($p['categoria'] ?? '') !== '') {
            $piezas = $this->analizar($p['categoria'])['piezas'];
        }

        return [
            'producto' => $p,
            'codigo' => str_replace(' ', '', static::normalizar((string) ($p['codigo'] ?? ''))),
            'marcas' => array_values(array_unique(array_map(static::familia(...), $marcas))),
            'piezas' => $piezas,
            // cada modelo compatible, con y sin espacios
            'frases' => array_map(fn ($f) => ['junto' => implode('', $f), 'palabras' => $f], $frases),
            'texto' => $texto = static::normalizar(implode(' ', [$p['nombre'] ?? '', $p['marca'] ?? '', $p['modelos'] ?? '', $p['categoria'] ?? '', $p['calidad'] ?? ''])),
            // para accesorios y todo lo que no es "pieza + modelo" ("control game sir tarantula 8k")
            'palabras' => array_values(array_unique(array_filter(explode(' ', $texto)))),
            'junto' => str_replace(' ', '', $texto),
        ];
    }

    // ------------------------------------------------------------------ búsqueda

    /**
     * Busca la pieza más parecida a lo que escribió el cliente o el empleado.
     *
     * @return array{vago: bool, marca: ?string, pieza: ?string, modelo: string, resultados: array<int, array{producto: array, puntos: float, nivel: string}>}
     */
    public function buscar(string $consulta, int $limite = 10): array
    {
        $q = $this->analizar($consulta);
        $modelo = implode('', $q['modelo']);
        $codigo = str_replace(' ', '', static::normalizar($consulta));
        $resultados = [];

        foreach ($this->indice as $item) {
            // código exacto (lector de código de barras)
            if ($codigo !== '' && $item['codigo'] !== '' && $item['codigo'] === $codigo) {
                $resultados[] = ['producto' => $item['producto'], 'puntos' => 2.0, 'nivel' => 'exacto'];
                continue;
            }
            if ($modelo === '') {
                continue;
            }
            // marca distinta: G54 de Motorola no es lo mismo que otro G54
            $marcasQ = array_map(static::familia(...), $q['marcas']);
            if ($marcasQ && $item['marcas'] && ! array_intersect($marcasQ, $item['marcas'])) {
                continue;
            }
            // pieza distinta: si pide pantalla no le ofrecemos la batería
            if ($q['piezas'] && $item['piezas'] && ! array_intersect($q['piezas'], $item['piezas'])) {
                continue;
            }
            $puntos = 0.0;
            foreach ($item['frases'] as $f) {
                $puntos = max($puntos, static::parecido($modelo, $f['junto'], $f['palabras']));
            }
            // por palabras (accesorios y nombres que no son "pieza + modelo"), si el modelo no ya decidió:
            // todas las que pidió vienen en el nombre => es esa; la mitad o más => parecida
            if ($puntos < 0.5) {
                $hallo = count(array_filter($q['modelo'], fn ($w) => static::palabraEn($w, $item)));
                $cuantas = count($q['modelo']);
                if ($hallo === $cuantas) {
                    $puntos = 0.9;
                } elseif ($cuantas >= 2 && $hallo * 2 >= $cuantas) {
                    $puntos = 0.4 + 0.3 * $hallo / $cuantas;
                }
            }
            if ($puntos <= 0) {
                continue;
            }
            if ($q['piezas'] && $item['piezas']) {
                $puntos += 0.1;
            }
            if ($q['marcas'] && $item['marcas']) {
                $puntos += 0.05;
            }
            $resultados[] = ['producto' => $item['producto'], 'puntos' => round($puntos, 3), 'nivel' => $puntos >= 1 ? 'exacto' : 'parecido'];
        }

        usort($resultados, fn ($a, $b) => [$b['puntos'], $a['producto']['nombre']] <=> [$a['puntos'], $b['producto']['nombre']]);

        return [
            'vago' => $modelo === '' && ! $resultados,
            'marca' => $q['marcas'][0] ?? null,
            'pieza' => $q['piezas'][0] ?? null,
            'modelo' => implode(' ', $q['modelo']),
            'resultados' => array_slice($resultados, 0, $limite),
        ];
    }

    /**
     * Qué tanto se parece el modelo que piden al de una pieza (0 = nada, 1 = igual).
     * Los números tienen que ser los mismos; en las letras se aceptan faltas pequeñas.
     */
    public static function parecido(string $pedido, string $pieza, array $palabras = []): float
    {
        if ($pedido === '' || $pieza === '') {
            return 0;
        }
        if ($pedido === $pieza) {
            return 1;
        }
        // "g54" contra "g54 power": el de la pieza es más largo (pero no "g5" contra "g54")
        if (str_starts_with($pieza, $pedido) && ! static::cortaNumero($pedido, $pieza)) {
            return 0.85;
        }
        // uno de los modelos técnicos de la lista ("xt2343" contra "xt2343 1")
        foreach ($palabras as $w) {
            if ($w === $pedido) {
                return 0.85;
            }
        }
        // "iphone 13 pro" contra "iphone 13": piden algo más específico
        if (str_starts_with($pedido, $pieza) && ! static::cortaNumero($pieza, $pedido)) {
            return 0.6;
        }
        // faltas de ortografía: mismos números, letras casi iguales
        preg_match_all('/[0-9]+/', $pedido, $n1);
        preg_match_all('/[0-9]+/', $pieza, $n2);
        if ($n1[0] !== $n2[0]) {
            return 0;
        }
        $permitido = max(strlen($pedido), strlen($pieza)) >= 7 ? 2 : 1;
        if (! $n1[0] && min(strlen($pedido), strlen($pieza)) < 4) {
            return 0;   // modelos cortos sin número ("xr", "se"): tienen que ser exactos
        }
        $d = levenshtein($pedido, $pieza);

        return $d <= $permitido ? 0.75 - 0.05 * $d : 0;
    }

    /** "g5" es el principio de "g54" pero es otro número: no cuenta como el mismo modelo. */
    private static function cortaNumero(string $corto, string $largo): bool
    {
        return ctype_digit(substr($corto, -1)) && ctype_digit($largo[strlen($corto)] ?? 'x');
    }

    /** Solo saluda ("hola", "buenas tardes", "holaaa qué tal"), sin preguntar nada todavía. */
    public static function esSaludo(string $texto): bool
    {
        $palabras = array_filter(explode(' ', static::normalizar($texto)));
        if (! $palabras || count($palabras) > 6) {
            return false;
        }
        $hola = false;
        foreach ($palabras as $p) {
            if (preg_match('/^(h?o+l+a+s?|holi+s?|buen[oa]?s?|bueno|dias?|tardes?|noches?|saludos?|hey|hi|hello|que|tal|onda|como|esta|estan|disculp[ae]|oiga|oye|amig[oa]|joven|jefe|bro|info|informacion|me|puede|pueden|ayudar|una|pregunta)$/', $p)) {
                $hola = $hola || preg_match('/^(h?o+l+a+s?|holi+s?|buen[oa]?s?|saludos?|hey|hi|hello|que|disculp[ae]|oiga|oye)$/', $p) === 1;
                continue;
            }

            return false;
        }

        return $hola;
    }

    /** Cuántas palabras con sentido trae (sin saludos ni relleno). */
    public static function palabrasUtiles(string $texto): int
    {
        return count(array_filter(explode(' ', static::normalizar($texto)), fn ($p) => $p !== '' && ! in_array($p, self::RELLENO, true) && ! static::rellenoConFalta($p)));
    }

    /**
     * Para la lista del inventario: si no hay modelo (solo "pantalla" o "motorola"), filtra por palabras.
     *
     * @return array<int, int> ids de producto en orden
     */
    public function filtrar(string $consulta): array
    {
        $r = $this->buscar($consulta, PHP_INT_MAX);
        if ($r['resultados']) {
            return array_map(fn ($x) => $x['producto']['id'], $r['resultados']);
        }
        $q = $this->analizar($consulta);
        $palabras = array_filter(explode(' ', static::normalizar($consulta)));
        $ids = [];
        foreach ($this->indice as $item) {
            $ok = true;
            foreach ($palabras as $w) {
                $c = $this->canonica($w);
                $esta = in_array($c, $item['marcas'], true) || in_array(static::familia($c), $item['marcas'], true)
                    || in_array($c, $item['piezas'], true) || str_contains($item['texto'], $w) || str_contains($item['codigo'], $w);
                if (! $esta && ! in_array($w, self::RELLENO, true)) {
                    $ok = false;
                    break;
                }
            }
            if ($ok && ($palabras || $q['piezas'] || $q['marcas'])) {
                $ids[] = $item['producto']['id'];
            }
        }

        return $ids;
    }
}
