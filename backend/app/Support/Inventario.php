<?php

namespace App\Support;

use App\Models\AperturaCaja;
use App\Models\Bitacora;
use App\Models\Credito;
use App\Models\Existencia;
use App\Models\Locatario;
use App\Models\Movimiento;
use App\Models\Pago;
use App\Models\Producto;
use App\Models\Salida;
use App\Models\Sucursal;
use App\Models\Venta;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Movimientos de inventario. Cada uno actualiza la existencia de la sucursal y queda en el kárdex.
 * - Entrada (compra): suma piezas; si se pagó con dinero de la caja, registra la salida de dinero.
 * - Venta de mostrador: resta piezas y registra el cobro en la caja.
 * - Ajuste: deja la existencia en lo que se contó.
 * - Traspaso: resta en esta sucursal y suma en la otra.
 * - Alta exprés: lo que se vende sin estar dado de alta (o marcando 0) entra primero como encontrado en bodega.
 */
class Inventario
{
    /** Existencia (bloqueada para escribir) del producto en una sucursal; la crea en 0 si no existe. */
    private static function existencia(Producto $p, int $sucursalId): Existencia
    {
        $e = Existencia::withoutGlobalScopes()->where('sucursal_id', $sucursalId)->where('producto_id', $p->id)->lockForUpdate()->first();
        if (! $e) {
            $e = new Existencia(['producto_id' => $p->id, 'cantidad' => 0]);
            $e->taller_id = $p->taller_id;
            $e->sucursal_id = $sucursalId;
            $e->save();
        }
        return $e;
    }

    private static function registrar(Producto $p, int $sucursalId, string $tipo, int $cantidad, array $extra = []): Movimiento
    {
        $e = static::existencia($p, $sucursalId);
        $e->cantidad += $cantidad;
        $e->save();
        $m = new Movimiento($extra + ['producto_id' => $p->id, 'tipo' => $tipo, 'cantidad' => $cantidad,
            'existencia' => $e->cantidad, 'user_id' => auth()->id()]);
        $m->taller_id = $p->taller_id;
        $m->sucursal_id = $sucursalId;
        $m->save();
        return $m;
    }

    private static function validarQueAlcance(Producto $p, int $sucursalId, int $piezas): void
    {
        $hay = static::existencia($p, $sucursalId)->cantidad;
        if ($piezas > $hay) {
            throw new RuntimeException("Solo hay {$hay} pieza(s) de {$p->nombre} en esta sucursal.");
        }
    }

    public static function entrada(Producto $p, int $piezas, float $costoTotal, bool $pagadoDeCaja, string $nota = ''): Movimiento
    {
        return DB::transaction(function () use ($p, $piezas, $costoTotal, $pagadoDeCaja, $nota) {
            $salidaId = null;
            if ($pagadoDeCaja && $costoTotal > 0) {
                $salidaId = Salida::create([
                    'fecha' => now(), 'concepto' => "Compra: {$piezas} x {$p->nombre}", 'categoria' => 'Refacciones',
                    'monto' => $costoTotal, 'notas' => $nota, 'user_id' => auth()->id(),
                ])->id;
            }
            return static::registrar($p, Sucursal::actualId(), Movimiento::ENTRADA, $piezas,
                ['importe' => $costoTotal, 'nota' => $nota, 'salida_id' => $salidaId]);
        });
    }

    /** Venta rápida de un solo producto (desde el menú del inventario): es una venta normal con un renglón. */
    public static function venta(Producto $p, int $piezas, float $total, string $nota = ''): Venta
    {
        return static::vender([['producto' => $p, 'cantidad' => $piezas, 'precio' => $piezas > 0 ? $total / $piezas : 0]],
            0, Venta::EFECTIVO, null);
    }

    /**
     * Venta de mostrador: descuenta las piezas de la sucursal, registra el cobro en la caja (con su método de pago)
     * y deja la venta con folio para el ticket.
     *
     * Cada renglón es de un producto del catálogo ("producto"; con "bodega" entra lo que falte para completar las piezas),
     * un alta exprés ("express": nombre, codigo, categoria, costo, piezas que hay) o algo conseguido en otro local
     * ("externo": nombre, local, costo, pagado = null, "caja" u "otro") o un producto común que no toca el inventario
     * ("comun": nombre, costo).
     *
     * @param  array<int, array{producto?: Producto, bodega?: bool, express?: array, externo?: array, comun?: array, cantidad: int, precio: float}>  $lineas
     */
    public static function vender(array $lineas, float $descuento, string $metodo, ?float $recibido, string $clienteNombre = '', string $clienteTelefono = '', ?Locatario $locatario = null, array $partes = []): Venta
    {
        // pago mixto: cada forma con su monto (EFECTIVO => 300, TARJETA => 500)
        $partes = $metodo === Venta::MIXTO
            ? array_filter(array_map(fn ($m) => round((float) $m, 2), array_intersect_key($partes, array_flip(Venta::METODOS))), fn ($m) => $m > 0)
            : [];
        if ($metodo === Venta::MIXTO && count($partes) < 2) {
            throw new RuntimeException('En el pago mixto usa al menos dos formas de pago con su monto.');
        }
        if (! $lineas) {
            throw new RuntimeException('Agrega al menos un producto.');
        }
        $sinConexion = SinConexion::activa();
        if ($sinConexion) {
            SinConexion::revisarVenta();
        } elseif ($motivo = AperturaCaja::motivoSinVenta()) {
            throw new RuntimeException($motivo);
        }
        // venta a locatario: queda a su nombre y el ticket va a su WhatsApp
        if ($locatario) {
            $clienteNombre = $locatario->nombre;
            $clienteTelefono = $clienteTelefono !== '' ? $clienteTelefono : (string) $locatario->whatsapp;
        }
        return DB::transaction(function () use ($lineas, $descuento, $metodo, $recibido, $clienteNombre, $clienteTelefono, $locatario, $partes, $sinConexion) {
            $sucursal = Sucursal::actualId();

            foreach ($lineas as $i => $l) {
                if (isset($l['express'])) {
                    $lineas[$i]['producto'] = static::altaExpress($l['express'], $l['cantidad'], $l['precio']);
                }
            }
            // si el mismo producto viene en varios renglones, se valida la suma
            $piezas = [];
            $bodega = [];
            $delCatalogo = array_filter($lineas, fn ($l) => isset($l['producto']));
            foreach ($delCatalogo as $l) {
                $id = $l['producto']->id;
                $piezas[$id] = ($piezas[$id] ?? 0) + $l['cantidad'];
                $bodega[$id] = ($bodega[$id] ?? false) || ($l['bodega'] ?? false);
            }
            $avisados = [];
            foreach ($delCatalogo as $l) {
                $p = $l['producto'];
                $faltan = $piezas[$p->id] - static::existencia($p, $sucursal)->cantidad;
                if ($faltan > 0 && $bodega[$p->id]) {
                    static::registrar($p, $sucursal, Movimiento::ENTRADA, $faltan,
                        ['importe' => round($faltan * (float) $p->costo, 2), 'nota' => 'Estaba en bodega (al venderlo)']);
                }
                if ($sinConexion) {
                    // la pieza ya se entregó y se cobró: la venta se guarda y la existencia queda en negativo
                    $quedan = static::existencia($p, $sucursal)->cantidad - $piezas[$p->id];
                    if ($quedan < 0 && ! isset($avisados[$p->id])) {
                        $avisados[$p->id] = true;
                        SinConexion::avisar("Se vendió sin conexión {$p->nombre} y ya no alcanzaba: la existencia quedó en {$quedan}. Revisa cuántas hay.",
                            ['producto_id' => $p->id, 'existencia' => $quedan]);
                    }
                    continue;
                }
                static::validarQueAlcance($p, $sucursal, $piezas[$p->id]);
            }

            $subtotal = round(array_sum(array_map(fn ($l) => $l['cantidad'] * $l['precio'], $lineas)), 2);
            $descuento = round(min(max(0, $descuento), $subtotal), 2);
            $total = round($subtotal - $descuento, 2);
            $credito = $metodo === Venta::CREDITO;
            if ($credito && ! $locatario) {
                throw new RuntimeException('Solo se vende a crédito a locatarios.');
            }
            if ($metodo === Venta::EFECTIVO && $recibido !== null && $recibido < $total) {
                throw new RuntimeException('El efectivo recibido (' . dinero($recibido) . ') no alcanza para el total (' . dinero($total) . ').');
            }
            if ($partes) {
                $suma = round(array_sum($partes), 2);
                if (abs($suma - $total) > 0.009) {
                    throw new RuntimeException('Las formas de pago suman ' . dinero($suma) . ' y el total es ' . dinero($total) . '.');
                }
                $efectivo = $partes[Venta::EFECTIVO] ?? 0;
                if ($recibido !== null && $efectivo > 0 && $recibido < $efectivo) {
                    throw new RuntimeException('El efectivo recibido (' . dinero($recibido) . ') no alcanza para la parte en efectivo (' . dinero($efectivo) . ').');
                }
            }
            $conEfectivo = $metodo === Venta::EFECTIVO || isset($partes[Venta::EFECTIVO]);

            $venta = Venta::create([
                'tipo' => $locatario ? Venta::LOCATARIO : Venta::CLIENTE, 'locatario_id' => $locatario?->id,
                'cliente_nombre' => trim($clienteNombre), 'cliente_telefono' => preg_replace('/\D/', '', $clienteTelefono),
                'subtotal' => $subtotal, 'descuento' => $descuento, 'total' => $total, 'metodo' => $metodo,
                // a crédito no entra dinero: queda debiendo hasta que abone
                'pagado' => $credito ? 0 : $total,
                'estatus' => $credito && $total > 0 ? Venta::PENDIENTE : Venta::PAGADA,
                'recibido' => $conEfectivo ? $recibido : null, 'user_id' => auth()->id(),
            ]);
            $pago = null;
            if (! $credito && $total > 0) {
                // en pago mixto queda un cobro por forma, para que el corte cuente cada una donde va
                foreach ($partes ?: [$metodo => $total] as $forma => $monto) {
                    $p = static::movimientoCaja($venta, $monto, $locatario ? 'Venta a locatario' : 'Venta', $forma);
                    $pago ??= $p;
                }
                $venta->update(['pago_id' => $pago->id]);
            }
            foreach ($lineas as $l) {
                $importe = round($l['cantidad'] * $l['precio'], 2);
                if (isset($l['comun'])) {
                    $venta->detalles()->create([
                        'nombre' => trim($l['comun']['nombre']), 'cantidad' => $l['cantidad'], 'precio' => round($l['precio'], 2),
                        'costo' => round((float) ($l['comun']['costo'] ?? 0), 2), 'importe' => $importe,
                    ]);
                    continue;
                }
                if (isset($l['externo'])) {
                    $x = $l['externo'];
                    $d = $venta->detalles()->create([
                        'nombre' => trim($x['nombre']), 'cantidad' => $l['cantidad'], 'precio' => round($l['precio'], 2),
                        'costo' => round((float) $x['costo'], 2), 'importe' => $importe, 'local_origen' => trim($x['local']),
                    ]);
                    if (($x['pagado'] ?? null) && (float) $x['costo'] > 0) {
                        OtrosLocales::liquidar([$d->id], $x['pagado']);
                    }
                    continue;
                }
                $p = $l['producto'];
                $venta->detalles()->create([
                    'producto_id' => $p->id, 'nombre' => $p->nombre, 'cantidad' => $l['cantidad'],
                    'precio' => round($l['precio'], 2), 'costo' => $p->costo, 'importe' => $importe,
                ]);
                static::registrar($p, $sucursal, Movimiento::VENTA, -$l['cantidad'],
                    ['importe' => $importe, 'nota' => "Venta {$venta->folio}", 'pago_id' => $pago?->id, 'venta_id' => $venta->id]);
            }
            return $venta;
        });
    }

    /**
     * Da de alta al vuelo un producto que se está vendiendo, con las piezas que hay en bodega.
     * Queda "por completar" para que el dueño le ponga después costo, mínimo y lo demás.
     */
    private static function altaExpress(array $x, int $vendidas, float $precio): Producto
    {
        $nombre = trim($x['nombre']);
        $codigo = trim($x['codigo'] ?? '');
        $ya = Producto::where(fn ($q) => $q->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])
            ->when($codigo !== '', fn ($w) => $w->orWhere('codigo', $codigo)))->first();
        if ($ya) {
            throw new RuntimeException("Ya existe {$ya->nombre} en el inventario: búscalo y agrégalo desde ahí.");
        }
        $piezas = (int) ($x['piezas'] ?? $vendidas);
        if ($piezas < $vendidas) {
            throw new RuntimeException("De {$nombre} vendes {$vendidas} pieza(s) y dijiste que hay {$piezas}.");
        }
        $p = Producto::create([
            'nombre' => $nombre, 'codigo' => $codigo, 'categoria' => trim($x['categoria'] ?? ''),
            'departamento' => '', 'marca' => '', 'modelos' => '', 'calidad' => '',
            'costo' => round((float) ($x['costo'] ?? 0), 2), 'precio' => round($precio, 2), 'minimo' => 0, 'maximo' => 0, 'por_completar' => true,
        ]);
        static::registrar($p, Sucursal::actualId(), Movimiento::ENTRADA, $piezas,
            ['importe' => round($piezas * (float) $p->costo, 2), 'nota' => 'Alta exprés desde bodega']);

        return $p;
    }

    /** Entrada (+) o salida (-) de dinero de la caja ligada a una venta. */
    private static function movimientoCaja(Venta $venta, float $monto, string $concepto, string $metodo): Pago
    {
        $pago = new Pago([
            'fecha' => now(), 'venta_id' => $venta->id, 'locatario_id' => $venta->locatario_id,
            'descripcion' => "Venta {$venta->folio}" . ($venta->cliente_nombre ? " - {$venta->cliente_nombre}" : ''),
            'concepto' => $concepto, 'monto' => round($monto, 2),
            'metodo' => in_array($metodo, Venta::METODOS, true) ? $metodo : Venta::EFECTIVO, 'user_id' => auth()->id(),
        ]);
        $pago->taller_id = $venta->taller_id;
        $pago->sucursal_id = $venta->sucursal_id;
        $pago->save();
        return $pago;
    }

    /** Abono a una venta a crédito: entra a la caja de hoy; al completar el pago, la venta queda pagada. */
    public static function abonarVenta(Venta $venta, float $monto, string $metodo): void
    {
        if (SinConexion::activa() && $venta->estatus !== Venta::CANCELADA && $monto > $venta->saldo) {
            // el dinero ya se recibió: se registra completo y se avisa que pagó de más
            SinConexion::avisar("La venta {$venta->folio} recibió ".dinero($monto).' sin conexión y solo debía '.dinero($venta->saldo).'. Hay '
                .dinero($monto - $venta->saldo).' de más.', ['venta_id' => $venta->id]);
        } elseif ($venta->estatus !== Venta::PENDIENTE || $venta->saldo <= 0) {
            throw new RuntimeException("La venta {$venta->folio} no tiene saldo pendiente.");
        } elseif ($monto > $venta->saldo) {
            throw new RuntimeException('Solo debe ' . dinero($venta->saldo) . ' de esta venta.');
        }
        DB::transaction(function () use ($venta, $monto, $metodo) {
            static::movimientoCaja($venta, $monto, 'Abono a venta a crédito', $metodo);
            $venta->pagado = round((float) $venta->pagado + $monto, 2);
            if ($venta->saldo <= 0) {
                $venta->estatus = Venta::PAGADA;
            }
            $venta->save();
        });
    }

    /**
     * Devolución de productos de una venta. Las piezas regresan al inventario y la venta vale menos:
     * si era a crédito baja lo que debe; si ya había pagado de más, se le devuelve en efectivo
     * o (a locatarios) se le deja como saldo a favor.
     *
     * @param  array<int, int>  $piezas  id del renglón => piezas que regresa
     * @return array{valor: float, reembolso: float, destino: string}
     */
    public static function devolver(Venta $venta, array $piezas, string $destino = 'efectivo', string $nota = ''): array
    {
        if ($venta->estatus === Venta::CANCELADA) {
            throw new RuntimeException('Esta venta está cancelada.');
        }
        $piezas = array_filter(array_map('intval', $piezas), fn ($n) => $n > 0);
        if (! $piezas) {
            throw new RuntimeException('Indica cuántas piezas regresa.');
        }
        return DB::transaction(function () use ($venta, $piezas, $destino, $nota) {
            $detalles = $venta->detalles()->whereIn('id', array_keys($piezas))->lockForUpdate()->get()->keyBy('id');
            // el descuento de la venta se reparte proporcionalmente
            $factor = (float) $venta->subtotal > 0 ? (float) $venta->total / (float) $venta->subtotal : 0;
            $valor = 0;
            foreach ($piezas as $id => $n) {
                $d = $detalles->get($id) ?? throw new RuntimeException('Ese producto no es de esta venta.');
                if ($n > $d->cantidad - $d->devuelto) {
                    throw new RuntimeException("De {$d->nombre} solo se pueden devolver " . ($d->cantidad - $d->devuelto) . ' pieza(s).');
                }
                $d->increment('devuelto', $n);
                $valor += $n * (float) $d->precio * $factor;
                $p = $d->producto_id ? Producto::find($d->producto_id) : null;
                if ($p) {
                    static::registrar($p, $venta->sucursal_id, Movimiento::DEVOLUCION, $n,
                        ['nota' => trim("Devolución venta {$venta->folio}. $nota"), 'venta_id' => $venta->id]);
                }
            }
            $valor = round($valor, 2);
            $venta->devuelto = round((float) $venta->devuelto + $valor, 2);

            // si ya pagó más de lo que ahora vale la venta, se le regresa la diferencia
            $reembolso = max(0, round((float) $venta->pagado - $venta->neto, 2));
            $alSaldo = $destino === 'saldo_favor' && $venta->locatario_id;
            if ($reembolso > 0) {
                if ($alSaldo) {
                    Credito::create([
                        'fecha' => now(), 'locatario_id' => $venta->locatario_id, 'tipo' => Credito::DEPOSITO,
                        'concepto' => "Devolución venta {$venta->folio}", 'monto' => $reembolso, 'user_id' => auth()->id(),
                    ]);
                } else {
                    static::movimientoCaja($venta, -$reembolso, 'Devolución de productos', Venta::EFECTIVO);
                }
                $venta->pagado = round((float) $venta->pagado - $reembolso, 2);
            }
            if ($venta->estatus === Venta::PENDIENTE && $venta->saldo <= 0) {
                $venta->estatus = Venta::PAGADA;
            }
            $venta->save();
            Bitacora::registrar('devolucion', "Devolución en la venta {$venta->folio} por ".dinero($valor)
                .($reembolso > 0 ? ' (se regresó '.dinero($reembolso).($alSaldo ? ' a su saldo a favor' : ' en efectivo').')' : '')
                .(trim($nota) !== '' ? ': '.trim($nota) : '.'), ['venta_id' => $venta->id, 'valor' => $valor, 'reembolso' => $reembolso]);

            return ['valor' => $valor, 'reembolso' => $reembolso, 'destino' => $reembolso > 0 ? ($alSaldo ? 'saldo_favor' : 'efectivo') : 'ninguno'];
        });
    }

    /** Cancela una venta: regresa las piezas que no se habían devuelto y lo que pagó sale de la caja de hoy. */
    public static function cancelar(Venta $venta): void
    {
        if ($venta->estatus === Venta::CANCELADA) {
            throw new RuntimeException("La venta {$venta->folio} ya estaba cancelada.");
        }
        DB::transaction(function () use ($venta) {
            foreach ($venta->detalles as $d) {
                $p = $d->producto_id ? Producto::find($d->producto_id) : null;
                $quedan = $d->cantidad - $d->devuelto;
                if ($p && $quedan > 0) {
                    static::registrar($p, $venta->sucursal_id, Movimiento::CANCELACION, $quedan,
                        ['nota' => "Cancelación venta {$venta->folio}", 'venta_id' => $venta->id]);
                }
            }
            if ((float) $venta->pagado > 0 && $venta->metodo === Venta::MIXTO) {
                // se regresa por la misma forma con la que entró: primero tarjeta y transferencia, lo demás en efectivo
                $porForma = $venta->pagos()->get()->groupBy('metodo')->map(fn ($g) => round((float) $g->sum('monto'), 2));
                $restante = (float) $venta->pagado;
                foreach ($porForma->except(Venta::EFECTIVO) as $forma => $neto) {
                    $monto = min($neto, $restante);
                    if ($monto > 0) {
                        static::movimientoCaja($venta, -$monto, 'Cancelación de venta', $forma);
                        $restante = round($restante - $monto, 2);
                    }
                }
                if ($restante > 0) {
                    static::movimientoCaja($venta, -$restante, 'Cancelación de venta', Venta::EFECTIVO);
                }
            } elseif ((float) $venta->pagado > 0) {
                static::movimientoCaja($venta, -(float) $venta->pagado, 'Cancelación de venta', $venta->metodo);
            }
            $venta->update(['estatus' => Venta::CANCELADA, 'cancelada_at' => now()]);
            Bitacora::registrar('venta_cancelada', "Canceló la venta {$venta->folio} de ".dinero((float) $venta->total)
                .($venta->cliente_nombre ? " ({$venta->cliente_nombre})" : '').'.', ['venta_id' => $venta->id, 'total' => (float) $venta->total]);
        });
    }

    /** Deja la existencia en lo que se contó físicamente. */
    public static function ajuste(Producto $p, int $contado, string $nota = ''): ?Movimiento
    {
        return DB::transaction(function () use ($p, $contado, $nota) {
            $antes = static::existencia($p, Sucursal::actualId())->cantidad;
            $dif = $contado - $antes;
            if ($dif === 0) {
                return null;
            }
            if ($nota !== 'Existencia inicial') {
                Bitacora::registrar('ajuste', "Ajustó {$p->nombre} de {$antes} a {$contado} pieza(s)".($nota ? ": {$nota}" : '.'),
                    ['producto_id' => $p->id, 'antes' => $antes, 'despues' => $contado]);
            }

            return static::registrar($p, Sucursal::actualId(), Movimiento::AJUSTE, $dif, ['nota' => $nota ?: 'Conteo físico']);
        });
    }

    /** Saca piezas del inventario de la sucursal de la orden para usarlas en una reparación. */
    public static function usarEnReparacion(Producto $p, int $piezas, int $sucursalId, string $nota): Movimiento
    {
        return DB::transaction(function () use ($p, $piezas, $sucursalId, $nota) {
            static::validarQueAlcance($p, $sucursalId, $piezas);

            return static::registrar($p, $sucursalId, Movimiento::REPARACION, -$piezas,
                ['importe' => round($piezas * (float) $p->costo, 2), 'nota' => $nota]);
        });
    }

    /** Regresa al inventario las piezas de una refacción que se quitó de la orden. */
    public static function regresarDeReparacion(Producto $p, int $piezas, int $sucursalId, string $nota): Movimiento
    {
        return DB::transaction(fn () => static::registrar($p, $sucursalId, Movimiento::REPARACION, $piezas, ['nota' => $nota]));
    }

    /** Manda piezas de esta sucursal a otra. */
    public static function traspaso(Producto $p, int $piezas, Sucursal $destino, string $nota = ''): void
    {
        static::traspasar($p, $piezas, Sucursal::actual(), $destino, $nota);
    }

    /** Trae a esta sucursal piezas que hay en otra sucursal o almacén (el mismo traspaso, al revés). */
    public static function traer(Producto $p, int $piezas, Sucursal $origen, string $nota = ''): void
    {
        static::traspasar($p, $piezas, $origen, Sucursal::actual(), $nota);
    }

    private static function traspasar(Producto $p, int $piezas, Sucursal $origen, Sucursal $destino, string $nota): void
    {
        DB::transaction(function () use ($p, $piezas, $origen, $destino, $nota) {
            if ($destino->id === $origen->id) {
                throw new RuntimeException('Elige una sucursal distinta a esta.');
            }
            $hay = static::existencia($p, $origen->id)->cantidad;
            if ($piezas > $hay) {
                throw new RuntimeException("Solo hay {$hay} pieza(s) de {$p->nombre} en {$origen->nombre}.");
            }
            static::registrar($p, $origen->id, Movimiento::TRASPASO, -$piezas, ['nota' => trim("A {$destino->nombre}. $nota")]);
            static::registrar($p, $destino->id, Movimiento::TRASPASO, $piezas, ['nota' => trim("De {$origen->nombre}. $nota")]);
            Bitacora::registrar('traspaso', "Traspasó {$piezas} x {$p->nombre} de {$origen->nombre} a {$destino->nombre}.",
                ['producto_id' => $p->id, 'piezas' => $piezas, 'origen' => $origen->id, 'destino' => $destino->id]);
        });
    }

    /**
     * En qué otras sucursales y almacenes del taller hay piezas de un producto (la actual no), lo que más tiene primero.
     *
     * @return array<int, array{id: int, nombre: string, es_almacen: bool, hay: int}>
     */
    public static function dondeHay(Producto $p): array
    {
        $sucursales = Sucursal::where('id', '!=', Sucursal::actualId())->get()->keyBy('id');
        $cantidades = Existencia::withoutGlobalScope('sucursal')->where('producto_id', $p->id)
            ->whereIn('sucursal_id', $sucursales->keys())->where('cantidad', '>', 0)->pluck('cantidad', 'sucursal_id');

        return $cantidades->sortDesc()->map(fn ($hay, $id) => [
            'id' => $id, 'nombre' => $sucursales[$id]->nombre, 'es_almacen' => $sucursales[$id]->es_almacen, 'hay' => (int) $hay,
        ])->values()->all();
    }

    /**
     * Piezas que hay de cada producto en las otras sucursales y almacenes del taller (sumadas), para avisar
     * "hay en otras" sin preguntar uno por uno.
     *
     * @return array<int, int>  producto_id => piezas
     */
    public static function enOtras(): array
    {
        return Existencia::withoutGlobalScope('sucursal')->where('sucursal_id', '!=', Sucursal::actualId())
            ->where('cantidad', '>', 0)->groupBy('producto_id')
            ->selectRaw('producto_id, SUM(cantidad) as piezas')->pluck('piezas', 'producto_id')
            ->map(fn ($n) => (int) $n)->all();
    }
}
