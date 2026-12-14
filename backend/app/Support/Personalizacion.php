<?php

namespace App\Support;

use App\Models\Ajuste;
use App\Models\OrdenReparacion;
use App\Models\Taller;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lo que cada taller ajusta a su gusto: cómo se ven sus documentos (PDF de la orden, nota de consolas,
 * ticket de venta) y qué pide cada formulario (puntos de la revisión, campos propios, campos ocultos u obligatorios).
 * Se guarda en ajustes como JSON y se mezcla con los valores de fábrica: lo que no se cambió queda igual que antes.
 */
class Personalizacion
{
    /** Tamaños de hoja: clave => [nombre, ancho y alto en puntos para dompdf]. */
    public const PAPELES = [
        'carta' => ['Carta', [0, 0, 612, 792]],
        'media_carta' => ['Media carta', [0, 0, 396, 612]],
        'ticket80' => ['Ticket 80 mm', null],
        'ticket58' => ['Ticket 58 mm', null],
    ];

    /** Documentos: secciones que se pueden ocultar y papeles que admite cada uno. */
    public const DOCUMENTOS = [
        'orden' => [
            'nombre' => 'Nota de reparación',
            'papeles' => ['carta', 'media_carta', 'ticket80', 'ticket58'],
            'secciones' => [
                'revision' => 'Revisión SÍ/NO', 'observaciones' => 'Observación', 'password' => 'Aviso de contraseña',
                'extras' => 'Campos propios', 'precios' => 'Total y resta', 'clausulas' => 'Cláusulas', 'firmas' => 'Líneas de firma', 'qr' => 'Código QR',
                'logo' => 'Logo', 'direccion' => 'Dirección y teléfono', 'fisico' => 'Estado físico',
            ],
            // partes que se pueden acomodar en otro orden
            'bloques' => ['cliente' => 'Cliente y equipo', 'revision' => 'Revisión SÍ/NO', 'fisico' => 'Estado físico', 'falla' => 'Falla y observación', 'condiciones' => 'Cláusulas, total y firmas', 'qr' => 'Código QR', 'texto' => 'Texto libre'],
            'etiquetas' => [
                'nombre' => 'Nombre', 'telefono' => 'Teléfono', 'equipo' => 'Equipo', 'falla' => 'Falla', 'observacion' => 'Observación',
                'recepcion' => 'Recepción', 'promesa' => 'Promesa', 'clausulas' => 'Cláusulas', 'clausulas_nota' => '¡Importante leer!',
                'total' => 'Total', 'pagado' => 'Pagado', 'resta' => 'Resta', 'firma_acepto' => 'Acepto términos y condiciones',
                'firma_entrega' => 'Firma de entrega', 'revision' => 'Revisión al recibir', 'fisico' => 'Estado físico', 'qr' => 'Escanea el código para ver el estatus de tu reparación', 'estatus' => 'Estatus',
            ],
            'defecto' => ['color' => '#b91c1c', 'titulo' => 'Orden de pedido', 'encabezado' => '', 'pie' => '', 'papel' => 'carta',
                'diseno' => 'moderno', 'letra' => 'auto', 'tamano' => 100, 'margen' => 'normal', 'logo_pos' => 'izquierda', 'logo_tam' => 'grande', 'clausulas' => '', 'texto' => ''],
        ],
        'consola' => [
            'nombre' => 'Nota de consolas',
            'papeles' => ['carta', 'media_carta'],
            'secciones' => [
                'precios' => 'Monto', 'extras' => 'Campos propios', 'firmas' => 'Líneas de firma', 'talon' => 'Talón para el cliente',
                'adornos' => 'Adornos de fondo', 'simbolos' => 'Símbolos de colores', 'logo' => 'Logo', 'direccion' => 'Dirección y WhatsApp',
            ],
            'bloques' => ['datos' => 'Cliente, servicio y monto', 'entrega_con' => 'Se entrega con', 'observaciones' => 'Observaciones', 'extras' => 'Campos propios',
                'entrega' => 'Datos de entrega', 'clausulas' => 'Condiciones', 'firmas' => 'Firmas', 'texto' => 'Texto libre'],
            'etiquetas' => [
                'cliente' => 'Cliente', 'fecha' => 'Fecha', 'folio' => 'Folio', 'servicio' => 'Servicio solicitado', 'modelo' => 'Modelo y color',
                'serie' => 'No. de serie', 'monto' => 'Monto', 'recibio' => 'Recibió/Entregó', 'entrega_con' => 'Se entrega con',
                'observaciones' => 'Observaciones', 'fecha_entrega' => 'Fecha de entrega', 'entregado' => 'Entregado:', 'garantia' => 'Tiempo garantía',
                'firma_cliente' => 'Firma del cliente', 'firma_recibe' => 'Firma de quien recibe', 'clausulas' => 'Condiciones',
            ],
            'defecto' => ['color' => '#d60b5c', 'titulo' => 'Recepción de consolas', 'encabezado' => '', 'pie' => '', 'papel' => 'carta',
                'diseno' => 'moderno', 'letra' => 'auto', 'tamano' => 100, 'margen' => 'normal', 'logo_pos' => 'izquierda', 'logo_tam' => 'grande', 'clausulas' => '', 'texto' => ''],
        ],
        'venta' => [
            'nombre' => 'Ticket de venta',
            'papeles' => ['ticket80', 'ticket58', 'carta'],
            'secciones' => ['logo' => 'Logo', 'direccion' => 'Dirección y teléfono', 'vendedor' => 'Quién vendió', 'cliente' => 'Cliente'],
            'bloques' => ['datos' => 'Folio, fecha y cliente', 'productos' => 'Productos', 'totales' => 'Totales y pago', 'clausulas' => 'Condiciones', 'texto' => 'Texto libre'],
            'etiquetas' => [
                'cliente' => 'Cliente', 'subtotal' => 'Subtotal', 'descuento' => 'Descuento', 'total' => 'TOTAL', 'cambio' => 'Cambio', 'clausulas' => 'Condiciones',
            ],
            'defecto' => ['color' => '#111111', 'titulo' => 'Venta', 'encabezado' => '', 'pie' => '', 'papel' => 'ticket80',
                'diseno' => 'moderno', 'letra' => 'auto', 'tamano' => 100, 'margen' => 'normal', 'logo_pos' => 'izquierda', 'logo_tam' => 'grande', 'clausulas' => '', 'texto' => ''],
        ],
    ];

    /**
     * Campos que ya existen en cada formulario y que el taller puede ocultar u obligar.
     * clave => [nombre, se puede obligar]
     */
    public const CAMPOS = [
        'orden' => [
            'cliente_apellido' => ['Apellido del cliente', true],
            'cliente_telefono2' => ['Otro teléfono del cliente', true],
            'cliente_email' => ['Correo del cliente', true],
            'equipo_imei' => ['IMEI / serie', true],
            'equipo_color' => ['Color del equipo', true],
            'equipo_accesorios' => ['Accesorios', true],
            'bloqueo' => ['Estado de bloqueo (PIN, patrón, contraseña)', false],
            'revision' => ['Revisión SÍ/NO', false],
            'observaciones' => ['Observación', true],
            'notas' => ['Notas', false],
            'fotos' => ['Fotografías', false],
            'tecnico' => ['Técnico', true],
            'estimado_listo' => ['Estimado listo el', true],
            'costo_estimado' => ['Costo estimado', true],
        ],
        'consola' => [
            'telefono' => ['WhatsApp del cliente', true],
            'recibio' => ['Recibió', true],
            'modelo_color' => ['Modelo y color', true],
            'serie' => ['No. de serie', true],
            'monto' => ['Monto', true],
            'anticipo' => ['Anticipo', true],
            'fecha_entrega' => ['Fecha de entrega', true],
            'garantia' => ['Tiempo de garantía', true],
            'entrega_con' => ['Se entrega con', true],
            'observaciones' => ['Observaciones', true],
        ],
    ];

    /** Letras que trae dompdf (con acentos y ñ). "auto": la que trae cada documento. */
    /**
     * Los 5 diseños de PDF. Moderno: franja de color y tarjetas. Clásico: el de antes.
     * Etiqueta y Ahorro de tinta: variantes del moderno (pdf/partes/variante). Doble copia: el moderno dos veces en una hoja.
     */
    public const DISENOS = [
        'moderno' => 'Moderno: franja de color y tarjetas',
        'etiqueta' => 'Etiqueta: folio en etiqueta y líneas finas',
        'tinta' => 'Ahorro de tinta: blanco y negro, sin fondos',
        'doble' => 'Doble copia: cliente y taller en una hoja',
        'clasico' => 'Clásico (el de antes)',
    ];

    public const LETRAS = ['auto' => 'La de siempre', 'sans' => 'Moderna (sin remates)', 'serif' => 'Clásica (con remates)', 'mono' => 'Máquina de escribir'];

    public const LETRAS_CSS = ['sans' => '"DejaVu Sans", sans-serif', 'serif' => '"DejaVu Serif", serif', 'mono' => '"DejaVu Sans Mono", monospace'];

    public const TAMANOS = [85 => 'Chica', 100 => 'Normal', 115 => 'Grande', 130 => 'Muy grande'];

    public const MARGENES = ['angosto' => 'Angostos', 'normal' => 'Normales', 'amplio' => 'Amplios'];

    public const LOGO_POS = ['izquierda' => 'Izquierda', 'centro' => 'Centro', 'derecha' => 'Derecha'];

    public const LOGO_TAM = ['chico' => 'Chico', 'mediano' => 'Mediano', 'grande' => 'Grande', 'muy_grande' => 'Muy grande'];

    public const TIPOS_EXTRA = ['texto' => 'Texto', 'numero' => 'Número', 'si_no' => 'Sí / No', 'lista' => 'Lista de opciones', 'fecha' => 'Fecha'];

    /** Tipos de equipo: cada uno tiene su revisión y sus partes de estado físico (una laptop no se revisa igual que un teléfono). */
    public const TIPOS_EQUIPO = ['celular' => 'Celular', 'tablet' => 'Tablet', 'laptop' => 'Laptop / computadora', 'otro' => 'Otro equipo'];

    /** Revisión SÍ/NO de fábrica por tipo de equipo. */
    public const REVISION_TIPO = [
        'tablet' => ['enciende' => 'Enciende', 'bateria' => 'Batería', 'cargador' => 'Cargador', 'pantalla' => 'Pantalla', 'touch' => 'Touch',
            'botones' => 'Botones', 'camaras' => 'Cámaras', 'audio' => 'Audio', 'wifi' => 'Wi-Fi', 'golpes' => 'Golpes', 'mojado' => 'Mojado'],
        'laptop' => ['enciende' => 'Enciende', 'pantalla' => 'Pantalla', 'teclado' => 'Teclado', 'touchpad' => 'Touchpad', 'bateria' => 'Batería',
            'cargador' => 'Cargador', 'puertos' => 'Puertos USB / HDMI', 'bisagras' => 'Bisagras', 'webcam' => 'Cámara web', 'audio' => 'Audio',
            'wifi' => 'Wi-Fi', 'disco' => 'Disco / SSD', 'golpes' => 'Golpes', 'mojado' => 'Mojado / derrame'],
        'otro' => ['enciende' => 'Enciende', 'cargador' => 'Cargador / cable', 'botones' => 'Botones', 'golpes' => 'Golpes', 'mojado' => 'Mojado'],
    ];

    /** Partes del estado físico (bueno, regular, dañado, roto, falta) de fábrica por tipo de equipo. */
    public const FISICO_TIPO = [
        'celular' => ['pantalla' => 'Pantalla', 'bateria' => 'Batería', 'placa' => 'Placa', 'conectores' => 'Conectores / puertos',
            'camaras' => 'Cámaras', 'botones' => 'Botones', 'carcasa' => 'Carcasa / tapa', 'audio' => 'Audio / micrófono'],
        'tablet' => ['pantalla' => 'Pantalla', 'bateria' => 'Batería', 'conectores' => 'Centro de carga', 'camaras' => 'Cámaras',
            'botones' => 'Botones', 'carcasa' => 'Carcasa', 'audio' => 'Bocinas'],
        'laptop' => ['pantalla' => 'Pantalla', 'teclado' => 'Teclado', 'touchpad' => 'Touchpad', 'bisagras' => 'Bisagras', 'tapa' => 'Tapa de pantalla',
            'base' => 'Base / carcasa', 'puertos' => 'Puertos', 'bateria' => 'Batería', 'cargador' => 'Cargador'],
        'otro' => ['carcasa' => 'Carcasa', 'botones' => 'Botones', 'conectores' => 'Conectores', 'cables' => 'Cables / accesorios'],
    ];

    /**
     * Colores de la aplicación (tema claro) que el taller puede cambiar: clave => [nombre, color de fábrica].
     * Los de fábrica son los de styles.scss; solo se guardan los que el taller cambió.
     */
    public const COLORES = [
        'banda' => ['Barra de arriba', '#363a7c'],
        'primario' => ['Botones y enlaces', '#2b2f80'],
        'fondo' => ['Fondo de la página', '#eceef3'],
        'tarjetas' => ['Tarjetas y cuadros', '#f9fafb'],
        'menu' => ['Menú de la izquierda', '#e6e9f0'],
        'texto' => ['Texto', '#2a2e47'],
        'texto_suave' => ['Texto secundario', '#61667b'],
        'borde' => ['Bordes', '#d9dce5'],
        'tabla_cabeza' => ['Encabezado de tablas', '#363a7c'],
        'tabla_cabeza_texto' => ['Letra del encabezado de tablas', '#ffffff'],
        'tabla_alterna' => ['Renglones alternos de tablas', '#eef0f6'],
        'tabla_linea' => ['Líneas de tablas', '#d3d7e2'],
        'peligro' => ['Deudas y errores', '#b4322a'],
        'exito' => ['Pagado y correcto', '#1e7a45'],
    ];

    /** Solo los colores que el taller cambió (válidos); lo demás queda de fábrica. */
    public static function colores(?int $tallerId = null): array
    {
        return static::limpiarColores(static::leer('colores_app', $tallerId));
    }

    private static function limpiarColores(array $c): array
    {
        $limpio = [];
        foreach (self::COLORES as $clave => [, $fabrica]) {
            $v = strtolower(trim((string) ($c[$clave] ?? '')));
            if (preg_match('/^#[0-9a-f]{6}$/', $v) && $v !== $fabrica) {
                $limpio[$clave] = $v;
            }
        }

        return $limpio;
    }

    public const ACCESORIOS = ['Control', 'Cable de corriente', 'Cable HDMI', 'Cargador', 'Caja', 'Base', 'Disco / memoria', 'Juego'];

    private static function leer(string $clave, ?int $tallerId): array
    {
        $tallerId ??= Taller::actualId();
        $json = $tallerId ? Ajuste::valorDe($tallerId, $clave, '') : '';
        $d = json_decode($json, true);

        return is_array($d) ? $d : [];
    }

    /** Cómo se ve un documento (con los valores de fábrica en lo que no se ha cambiado). */
    public static function documento(string $doc, ?int $tallerId = null): array
    {
        $def = self::DOCUMENTOS[$doc];
        $guardado = static::leer("doc_{$doc}", $tallerId);
        $d = array_merge($def['defecto'], array_intersect_key($guardado, $def['defecto']));
        if (! in_array($d['papel'], $def['papeles'], true)) {
            $d['papel'] = $def['defecto']['papel'];
        }
        $d['mostrar'] = [];
        foreach ($def['secciones'] as $s => $_) {
            $d['mostrar'][$s] = (bool) ($guardado['mostrar'][$s] ?? true);
        }
        $d['tamano'] = (int) $d['tamano'];
        $d['etiquetas'] = static::etiquetas($doc, $guardado['etiquetas'] ?? []);
        $d['bloques'] = static::bloques($doc, $guardado['bloques'] ?? []);
        // el pie de la nota de consolas se guardaba aparte
        if ($doc === 'consola' && $d['pie'] === '' && ! array_key_exists('pie', $guardado)) {
            $d['pie'] = Ajuste::valorDe($tallerId ?? (int) Taller::actualId(), 'consolas_pie', '');
        }

        return $d;
    }

    /** Qué pide un formulario: estado de cada campo, campos propios y (orden) puntos de revisión, (consola) accesorios. */
    public static function formulario(string $form, ?int $tallerId = null): array
    {
        $g = static::leer("form_{$form}", $tallerId);
        $campos = [];
        foreach (self::CAMPOS[$form] as $c => [, $obligable]) {
            $estado = $g['campos'][$c] ?? 'visible';
            $campos[$c] = in_array($estado, ['visible', 'oculto'], true) || ($estado === 'obligatorio' && $obligable) ? $estado : 'visible';
        }
        $f = ['campos' => $campos, 'extras' => array_values(array_filter($g['extras'] ?? [], 'is_array'))];
        if ($form === 'orden') {
            $lista = fn (array $m) => collect($m)->map(fn ($t, $c) => ['clave' => $c, 'texto' => $t])->values()->all();
            foreach (self::TIPOS_EQUIPO as $tipo => $_) {
                // la revisión de antes (una sola lista) era la de celulares
                $guardada = $g['revisiones'][$tipo] ?? ($tipo === 'celular' ? ($g['revision'] ?? null) : null);
                $f['revisiones'][$tipo] = is_array($guardada) ? array_values($guardada) : $lista(self::REVISION_TIPO[$tipo] ?? OrdenReparacion::REVISION);
                $f['fisicos'][$tipo] = is_array($g['fisicos'][$tipo] ?? null) ? array_values($g['fisicos'][$tipo]) : $lista(self::FISICO_TIPO[$tipo]);
            }
        } else {
            $f['accesorios'] = isset($g['accesorios']) && is_array($g['accesorios']) ? array_values($g['accesorios']) : self::ACCESORIOS;
        }

        return $f;
    }

    public static function tipo(?string $tipo): string
    {
        return array_key_exists((string) $tipo, self::TIPOS_EQUIPO) ? $tipo : 'otro';
    }

    /** Puntos de la revisión SÍ/NO del taller para ese tipo de equipo: clave => texto. */
    public static function revision(?int $tallerId = null, ?string $tipo = 'celular'): array
    {
        return collect(static::formulario('orden', $tallerId)['revisiones'][static::tipo($tipo)])->pluck('texto', 'clave')->all();
    }

    /** Todos los puntos de revisión de todos los tipos (para validar lo que llega). */
    public static function revisionTodos(?int $tallerId = null): array
    {
        return collect(static::formulario('orden', $tallerId)['revisiones'])->flatten(1)->pluck('texto', 'clave')->all();
    }

    /** Partes del estado físico para ese tipo de equipo: clave => texto. */
    public static function fisico(?int $tallerId = null, ?string $tipo = 'celular'): array
    {
        return collect(static::formulario('orden', $tallerId)['fisicos'][static::tipo($tipo)])->pluck('texto', 'clave')->all();
    }

    public static function estado(string $form, string $campo, ?int $tallerId = null): string
    {
        return static::formulario($form, $tallerId)['campos'][$campo] ?? 'visible';
    }

    /** Agrega "required" a los campos que el taller marcó como obligatorios. */
    public static function reglas(string $form, array $mapa, ?int $tallerId = null): array
    {
        $reglas = [];
        foreach ($mapa as $campo => [$atributo, $requerido]) {
            if (static::estado($form, $campo, $tallerId) === 'obligatorio') {
                $reglas[$atributo] = [$requerido];
            }
        }

        return $reglas;
    }

    /**
     * Valida y limpia los valores de los campos propios.
     *
     * @return array<string, string|int|float|bool>
     */
    public static function extras(string $form, mixed $valores, ?int $tallerId = null): array
    {
        $valores = is_array($valores) ? $valores : [];
        $limpio = [];
        $errores = [];
        foreach (static::formulario($form, $tallerId)['extras'] as $e) {
            $v = $valores[$e['clave']] ?? null;
            $v = is_string($v) ? trim($v) : $v;
            // sin contestar (un Sí/No contestado con "No" sí cuenta como contestado)
            if ($v === null || $v === '') {
                if ($e['obligatorio']) {
                    $errores["extras.{$e['clave']}"] = "Falta: {$e['etiqueta']}.";
                }

                continue;
            }
            $ok = match ($e['tipo']) {
                'numero' => is_numeric($v),
                'si_no' => is_bool($v) || in_array($v, ['si', 'no', '1', '0', 1, 0], true),
                'lista' => in_array($v, $e['opciones'] ?? [], true),
                'fecha' => is_string($v) && (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $v),
                default => is_scalar($v) && mb_strlen((string) $v) <= 500,
            };
            if (! $ok) {
                $errores["extras.{$e['clave']}"] = "Revisa el dato de: {$e['etiqueta']}.";

                continue;
            }
            $limpio[$e['clave']] = match ($e['tipo']) {
                'numero' => $v + 0,
                'si_no' => in_array($v, [true, 'si', '1', 1], true),
                default => (string) $v,
            };
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $limpio;
    }

    /**
     * Valida el formulario y sus campos propios juntos, para que el usuario vea todos los faltantes de una vez.
     *
     * @return array los datos validados, con "extras" ya limpio
     */
    public static function validar(\Illuminate\Http\Request $r, string $form, array $reglas, array $mensajes = [], array $nombres = []): array
    {
        $extras = [];
        $erroresExtras = [];
        try {
            $extras = static::extras($form, $r->input('extras'));
        } catch (ValidationException $e) {
            $erroresExtras = $e->errors();
        }
        $v = \Illuminate\Support\Facades\Validator::make($r->all(), $reglas, $mensajes, $nombres);
        $v->after(function ($v) use ($erroresExtras) {
            foreach ($erroresExtras as $campo => $mensajes) {
                foreach ($mensajes as $m) {
                    $v->errors()->add($campo, $m);
                }
            }
        });

        return ['extras' => $extras] + $v->validate();   // los extras limpios, no los que llegaron
    }

    /** Los campos propios con su valor, para la nota (solo los que van en el PDF y tienen algo). */
    public static function extrasParaNota(string $form, ?array $valores, ?int $tallerId = null): array
    {
        $filas = [];
        foreach (static::formulario($form, $tallerId)['extras'] as $e) {
            if (! ($e['en_pdf'] ?? true) || ! array_key_exists($e['clave'], $valores ?? [])) {
                continue;
            }
            $v = $valores[$e['clave']];
            $filas[] = [$e['etiqueta'], match ($e['tipo']) {
                'si_no' => $v ? 'Sí' : 'No',
                'fecha' => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $v, $m) ? "{$m[3]}/{$m[2]}/{$m[1]}" : (string) $v,
                default => (string) $v,
            }];
        }

        return $filas;
    }

    // ------------------------------------------------------------------ guardar

    public static function guardar(array $d): void
    {
        foreach (self::DOCUMENTOS as $doc => $def) {
            if (isset($d['documentos'][$doc]) && is_array($d['documentos'][$doc])) {
                Ajuste::poner("doc_{$doc}", json_encode(static::limpiarDocumento($doc, $d['documentos'][$doc]), JSON_UNESCAPED_UNICODE));
            }
        }
        static::guardarFormularios($d);
        if (isset($d['colores']) && is_array($d['colores'])) {
            Ajuste::poner('colores_app', json_encode(static::limpiarColores($d['colores'])));
        }
    }

    /** Lo que llega de la pantalla, limpio (colores válidos, textos cortos, papel permitido). */
    public static function limpiarDocumento(string $doc, array $x): array
    {
        $def = self::DOCUMENTOS[$doc];
            $limpio = [
                'color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($x['color'] ?? '')) ? strtolower($x['color']) : $def['defecto']['color'],
                'titulo' => mb_substr(trim((string) ($x['titulo'] ?? '')), 0, 60) ?: $def['defecto']['titulo'],
                'encabezado' => mb_substr(trim(str_replace("\r\n", "\n", (string) ($x['encabezado'] ?? ''))), 0, 300),
                'pie' => mb_substr(trim(str_replace("\r\n", "\n", (string) ($x['pie'] ?? ''))), 0, 600),
                'papel' => in_array($x['papel'] ?? '', $def['papeles'], true) ? $x['papel'] : $def['defecto']['papel'],
                'diseno' => array_key_exists($x['diseno'] ?? '', self::DISENOS) ? $x['diseno'] : 'moderno',
                'letra' => array_key_exists($x['letra'] ?? '', self::LETRAS) ? $x['letra'] : 'auto',
                'tamano' => array_key_exists((int) ($x['tamano'] ?? 0), self::TAMANOS) ? (int) $x['tamano'] : 100,
                'margen' => array_key_exists($x['margen'] ?? '', self::MARGENES) ? $x['margen'] : 'normal',
                'logo_pos' => array_key_exists($x['logo_pos'] ?? '', self::LOGO_POS) ? $x['logo_pos'] : $def['defecto']['logo_pos'],
                'logo_tam' => array_key_exists($x['logo_tam'] ?? '', self::LOGO_TAM) ? $x['logo_tam'] : $def['defecto']['logo_tam'],
                'clausulas' => mb_substr(trim(str_replace("\r\n", "\n", (string) ($x['clausulas'] ?? ''))), 0, 4000),
                'texto' => mb_substr(trim(str_replace("\r\n", "\n", (string) ($x['texto'] ?? ''))), 0, 1500),
                'etiquetas' => static::etiquetas($doc, (array) ($x['etiquetas'] ?? [])),
                'bloques' => static::bloques($doc, (array) ($x['bloques'] ?? [])),
                'mostrar' => [],
            ];
            foreach ($def['secciones'] as $s => $_) {
                $limpio['mostrar'][$s] = (bool) ($x['mostrar'][$s] ?? true);
            }

        return $limpio;
    }

    /** Nombres de los campos en el documento: los del taller y, donde no puso nada, los de fábrica. */
    public static function etiquetas(string $doc, array $x): array
    {
        $e = [];
        foreach (self::DOCUMENTOS[$doc]['etiquetas'] as $clave => $fabrica) {
            $v = mb_substr(trim((string) ($x[$clave] ?? '')), 0, 80);
            $e[$clave] = $v !== '' ? $v : $fabrica;
        }

        return $e;
    }

    /** Orden de las partes: el del taller, sin repetidas, y al final las que no acomodó. */
    public static function bloques(string $doc, array $x): array
    {
        $todos = array_keys(self::DOCUMENTOS[$doc]['bloques']);
        $orden = array_values(array_unique(array_intersect(array_map('strval', $x), $todos)));

        return [...$orden, ...array_values(array_diff($todos, $orden))];
    }

    /** El color mezclado con blanco (0 = el color, 1 = blanco): fondos suaves para el diseño moderno. */
    public static function tinte(string $hex, float $blanco): string
    {
        $c = array_map('hexdec', str_split(ltrim($hex, '#'), 2));

        return sprintf('#%02x%02x%02x', ...array_map(fn ($v) => (int) round($v + (255 - $v) * $blanco), $c));
    }

    /** Medidas listas para la plantilla: letra, escala de tamaños, márgenes y logo. */
    public static function estilo(array $doc, string $letraNormal): array
    {
        return [
            'letra' => self::LETRAS_CSS[$doc['letra'] === 'auto' ? $letraNormal : $doc['letra']],
            'k' => $doc['tamano'] / 100,
            'margen' => ['angosto' => 0.6, 'normal' => 1, 'amplio' => 1.5][$doc['margen']],
            'logo' => ['chico' => 0.7, 'mediano' => 1, 'grande' => 1.5, 'muy_grande' => 2][$doc['logo_tam']],
            // ahorro de tinta: sin fondos de color
            'suave' => $doc['diseno'] === 'tinta' ? '#ffffff' : static::tinte($doc['color'], 0.9),
            'medio' => $doc['diseno'] === 'tinta' ? '#6b7280' : static::tinte($doc['color'], 0.75),
        ];
    }

    private static function guardarFormularios(array $d): void
    {
        foreach (self::CAMPOS as $form => $campos) {
            if (! isset($d['formularios'][$form]) || ! is_array($d['formularios'][$form])) {
                continue;
            }
            $x = $d['formularios'][$form];
            $limpio = ['campos' => [], 'extras' => static::limpiarExtras($x['extras'] ?? [])];
            foreach ($campos as $c => [, $obligable]) {
                $e = $x['campos'][$c] ?? 'visible';
                $limpio['campos'][$c] = $e === 'oculto' || ($e === 'obligatorio' && $obligable) ? $e : 'visible';
            }
            if ($form === 'orden') {
                $actual = static::formulario('orden');
                foreach (self::TIPOS_EQUIPO as $tipo => $_) {
                    $rev = $x['revisiones'][$tipo] ?? ($tipo === 'celular' ? ($x['revision'] ?? null) : null);
                    $limpio['revisiones'][$tipo] = is_array($rev) ? static::limpiarRevision($rev) : $actual['revisiones'][$tipo];
                    $fis = $x['fisicos'][$tipo] ?? null;
                    $limpio['fisicos'][$tipo] = is_array($fis) ? static::limpiarRevision($fis) : $actual['fisicos'][$tipo];
                }
            } else {
                $limpio['accesorios'] = array_values(array_unique(array_filter(array_map(
                    fn ($a) => mb_substr(trim((string) $a), 0, 40), (array) ($x['accesorios'] ?? [])))));
            }
            Ajuste::poner("form_{$form}", json_encode($limpio, JSON_UNESCAPED_UNICODE));
        }
    }

    /** Puntos de revisión: se conserva la clave de los que ya existían (para leer bien las órdenes viejas). */
    private static function limpiarRevision(array $puntos): array
    {
        $usadas = [];
        $limpio = [];
        foreach (array_slice($puntos, 0, 30) as $p) {
            $texto = mb_substr(trim((string) ($p['texto'] ?? '')), 0, 40);
            if ($texto === '') {
                continue;
            }
            $clave = preg_match('/^[a-z0-9_]{1,40}$/', (string) ($p['clave'] ?? '')) ? $p['clave'] : Str::slug($texto, '_');
            $base = $clave ?: 'punto';
            for ($n = 2; isset($usadas[$clave]); $n++) {
                $clave = "{$base}_{$n}";
            }
            $usadas[$clave] = true;
            $limpio[] = ['clave' => $clave, 'texto' => $texto];
        }

        return $limpio;
    }

    private static function limpiarExtras(array $extras): array
    {
        $usadas = [];
        $limpio = [];
        foreach (array_slice($extras, 0, 20) as $e) {
            $etiqueta = mb_substr(trim((string) ($e['etiqueta'] ?? '')), 0, 60);
            if ($etiqueta === '') {
                continue;
            }
            $tipo = array_key_exists($e['tipo'] ?? '', self::TIPOS_EXTRA) ? $e['tipo'] : 'texto';
            $clave = preg_match('/^x_[a-z0-9_]{1,40}$/', (string) ($e['clave'] ?? '')) ? $e['clave'] : 'x_'.(Str::slug($etiqueta, '_') ?: 'campo');
            $base = $clave;
            for ($n = 2; isset($usadas[$clave]); $n++) {
                $clave = "{$base}_{$n}";
            }
            $usadas[$clave] = true;
            $opciones = $tipo === 'lista' ? array_values(array_unique(array_filter(array_map(
                fn ($o) => mb_substr(trim((string) $o), 0, 60), (array) ($e['opciones'] ?? []))))) : [];
            if ($tipo === 'lista' && ! $opciones) {
                $tipo = 'texto';
            }
            $limpio[] = ['clave' => $clave, 'etiqueta' => $etiqueta, 'tipo' => $tipo, 'opciones' => $opciones,
                'obligatorio' => (bool) ($e['obligatorio'] ?? false), 'en_pdf' => (bool) ($e['en_pdf'] ?? true)];
        }

        return $limpio;
    }

    /** Todo junto, para la pantalla de personalizar y los formularios. */
    public static function todo(?int $tallerId = null): array
    {
        $docs = [];
        foreach (self::DOCUMENTOS as $doc => $def) {
            $docs[$doc] = static::documento($doc, $tallerId);
        }

        return [
            'documentos' => $docs,
            'formularios' => ['orden' => static::formulario('orden', $tallerId), 'consola' => static::formulario('consola', $tallerId)],
            'colores' => (object) static::colores($tallerId),
            'opciones' => [
                'colores' => collect(self::COLORES)->map(fn ($c) => ['nombre' => $c[0], 'fabrica' => $c[1]])->all(),
                'documentos' => collect(self::DOCUMENTOS)->map(fn ($d) => ['nombre' => $d['nombre'], 'secciones' => $d['secciones'],
                    'papeles' => collect($d['papeles'])->mapWithKeys(fn ($p) => [$p => self::PAPELES[$p][0]])])->all(),
                'campos' => collect(self::CAMPOS)->map(fn ($c) => collect($c)->map(fn ($x) => ['nombre' => $x[0], 'obligable' => $x[1]]))->all(),
                'tipos_extra' => self::TIPOS_EXTRA,
                'tipos_equipo' => self::TIPOS_EQUIPO,
                'disenos' => self::DISENOS, 'letras' => self::LETRAS, 'tamanos' => self::TAMANOS, 'margenes' => self::MARGENES,
                'logo_pos' => self::LOGO_POS, 'logo_tam' => self::LOGO_TAM,
                'bloques' => collect(self::DOCUMENTOS)->map(fn ($d) => $d['bloques'])->all(),
                'etiquetas' => collect(self::DOCUMENTOS)->map(fn ($d) => $d['etiquetas'])->all(),
            ],
        ];
    }

    /** Tamaño de hoja para dompdf; los tickets crecen a lo largo según lo que lleven. */
    public static function papel(string $papel, float $altoMm = 200): array
    {
        return match ($papel) {
            'ticket80' => [0, 0, 80 * 2.8346, $altoMm * 2.8346],
            'ticket58' => [0, 0, 58 * 2.8346, $altoMm * 2.8346],
            default => self::PAPELES[$papel][1] ?? self::PAPELES['carta'][1],
        };
    }
}
