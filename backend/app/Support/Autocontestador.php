<?php

namespace App\Support;

use App\Models\Ajuste;
use App\Models\Existencia;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\Taller;

/**
 * Contesta solo "¿tienen pantalla de moto g54?": busca la pieza más parecida en el inventario del taller
 * (todas sus sucursales) y arma la respuesta lista para mandarse por WhatsApp o mostrarse en la página pública.
 * No depende de un canal: la usan la pantalla del inventario, la página pública y, cuando se conecte,
 * el WhatsApp que reciba los mensajes.
 */
class Autocontestador
{
    public const PRECIO = 'bot_precio';   // '1' = decir el precio en la respuesta
    public const TOKEN = 'bot_token';     // enlace de la página pública; vacío = página apagada
    public const WHATSAPP = 'bot_whatsapp';            // '1' = contestar solo en el WhatsApp vinculado por QR
    public const WHATSAPP_TOKEN = 'bot_whatsapp_token'; // código de la dirección a la que avisa Evolution

    private const PIEZA = [
        'pantalla' => 'pantalla', 'bateria' => 'batería', 'centrocarga' => 'centro de carga', 'tapa' => 'tapa',
        'camara' => 'cámara', 'mica' => 'mica', 'funda' => 'funda', 'cargador' => 'cargador', 'flex' => 'flex',
        'bocina' => 'bocina', 'boton' => 'botón',
    ];

    /** Lo que se considera "sí es esa pieza" (exacto, o el modelo es una variante o un modelo técnico de la lista). */
    public const SEGURO = 0.85;

    /**
     * @return array{texto: string, vago: bool, marca: ?string, pieza: ?string, modelo: string, resultados: array}
     */
    public static function responder(int $tallerId, string $mensaje, ?bool $conPrecio = null): array
    {
        $conPrecio ??= Ajuste::valorDe($tallerId, self::PRECIO, '1') === '1';
        $productos = Producto::withoutGlobalScopes()->where('taller_id', $tallerId)
            ->get(['id', 'codigo', 'nombre', 'categoria', 'marca', 'modelos', 'calidad', 'precio']);
        $existencias = Existencia::withoutGlobalScopes()->where('taller_id', $tallerId)->where('cantidad', '>', 0)
            ->get(['producto_id', 'sucursal_id', 'cantidad'])->groupBy('producto_id');
        $sucursales = Sucursal::withoutGlobalScopes()->where('taller_id', $tallerId)->pluck('nombre', 'id');

        $busqueda = (new BuscadorPiezas($productos->map->only(['id', 'codigo', 'nombre', 'categoria', 'marca', 'modelos', 'calidad'])))
            ->buscar($mensaje, 8);
        $porId = $productos->keyBy('id');
        $resultados = array_map(function ($r) use ($porId, $existencias, $sucursales) {
            $p = $porId[$r['producto']['id']];
            $ex = $existencias->get($p->id, collect());

            return [
                'id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre, 'calidad' => (string) $p->calidad, 'modelos' => (string) $p->modelos, 'precio' => (float) $p->precio,
                'hay' => (int) $ex->sum('cantidad'), 'puntos' => $r['puntos'], 'nivel' => $r['nivel'],
                'sucursales' => $ex->map(fn ($e) => ['nombre' => $sucursales[$e->sucursal_id] ?? '', 'cantidad' => $e->cantidad])->values(),
            ];
        }, $busqueda['resultados']);

        $taller = (string) Taller::whereKey($tallerId)->value('nombre');
        $busqueda['saludo'] = BuscadorPiezas::esSaludo($mensaje);

        return ['texto' => static::texto($busqueda, $resultados, $conPrecio, $taller, count($sucursales) > 1), 'resultados' => $resultados] + $busqueda;
    }

    private static function texto(array $b, array $resultados, bool $conPrecio, string $taller, bool $variasSucursales): string
    {
        $firma = $taller !== '' ? "\n— {$taller}" : '';
        if ($b['saludo']) {
            return '¡Hola! 👋 Gracias por escribir'.($taller !== '' ? " a {$taller}" : '').".\n"
                .'Si buscas una pieza, mándame cuál y el modelo de tu equipo, por ejemplo: *pantalla MOTOROLA G54*. No tiene que ir exacto.';
        }
        if ($b['vago']) {
            $que = $b['pieza'] ? ' la '.self::PIEZA[$b['pieza']] : ' la pieza';

            return "¡Hola! Para checar si tenemos{$que}, mándame la marca y el modelo de tu equipo, por ejemplo: *MOTOROLA G54* (MOTO G54 es lo mismo).\n"
                ."Si no sabes el modelo, viene en Ajustes > Acerca del teléfono (modelo técnico, ej. XT2343-1).{$firma}";
        }
        $pedido = trim(($b['pieza'] ? self::PIEZA[$b['pieza']].' ' : '').($b['marca'] ? ucfirst($b['marca']).' ' : '').mb_strtoupper($b['modelo']));
        $seguros = array_values(array_filter($resultados, fn ($r) => $r['puntos'] >= self::SEGURO));
        $linea = function ($r) use ($conPrecio, $variasSucursales) {
            $t = "• {$r['nombre']}".($r['calidad'] !== '' && ! str_contains(mb_strtolower($r['nombre']), mb_strtolower($r['calidad'])) ? " ({$r['calidad']})" : '');
            if ($r['hay'] > 0) {
                $t .= " — {$r['hay']} disponible".($r['hay'] === 1 ? '' : 's');
                if ($variasSucursales && count($r['sucursales'])) {
                    $t .= ' ('.collect($r['sucursales'])->map(fn ($s) => "{$s['nombre']}: {$s['cantidad']}")->implode(', ').')';
                }
            } else {
                $t .= ' — agotada';
            }

            $t .= $conPrecio && $r['precio'] > 0 ? ' — '.dinero($r['precio']) : '';
            // con qué otros modelos es compatible (lo que se capturó en "Modelos compatibles")
            $compatibles = implode(', ', array_filter(array_map('trim', preg_split('/[,;\/|\n]+/', $r['modelos']))));

            return $t.($compatibles !== '' ? "\n   Compatible con: {$compatibles}" : '');
        };

        if ($seguros) {
            $conExistencia = array_values(array_filter($seguros, fn ($r) => $r['hay'] > 0));
            if ($conExistencia) {
                return "¡Sí tenemos! ✅\n".implode("\n", array_map($linea, array_slice($conExistencia, 0, 4)))
                    ."\n¿Te la apartamos?{$firma}";
            }

            return "Por ahora no tenemos en existencia: *{$seguros[0]['nombre']}* ❌\n¿Quieres que te avisemos cuando llegue?{$firma}";
        }
        // el modelo técnico solo sirve para piezas de celular; para un accesorio se piden más datos
        $masDatos = $b['pieza'] || $b['marca']
            ? 'mándame tu modelo técnico (viene en Ajustes > Acerca del teléfono, ej. XT2343-1)'
            : 'mándame más datos (marca, modelo o una foto)';
        if ($resultados) {
            return "No encontré exactamente {$pedido}, pero tengo algo parecido:\n".implode("\n", array_map($linea, array_slice($resultados, 0, 4)))
                ."\n¿Es alguno de estos? Si no, {$masDatos}.{$firma}";
        }

        return "No encontré {$pedido} en el inventario ❌\nSi quieres, {$masDatos} y lo revisamos.{$firma}";
    }
}
