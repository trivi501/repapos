<?php

namespace App\Support;

use App\Models\Ajuste;
use App\Models\Locatario;
use App\Models\OrdenReparacion;
use App\Models\Telefono;
use App\Models\Venta;
use Illuminate\Support\Collection;

/**
 * Arma enlaces wa.me: abren WhatsApp (en la PC o en el celular) con el mensaje ya escrito,
 * solo falta presionar Enviar. No usa la API de WhatsApp Business.
 */
class WhatsApp
{
    /** 10 dígitos = número nacional, se le antepone la lada del país (52 = México). */
    public static function numero(?string $numero): ?string
    {
        $d = preg_replace('/\D/', '', (string) $numero);
        if ($d === '') {
            return null;
        }

        return strlen($d) === 10 ? preg_replace('/\D/', '', Ajuste::valor('lada', '52')).$d : $d;
    }

    /** Sin número abre WhatsApp para elegir el contacto a mano. */
    public static function link(?string $numero, string $texto): string
    {
        $n = static::numero($numero);

        return 'https://wa.me/'.($n ?? '').'?text='.rawurlencode(static::quitarEmojis($texto));
    }

    /**
     * WhatsApp para Windows cambia los emojis que llegan por enlace por "�" (los acentos sí los respeta),
     * así que se quitan antes de armar el enlace.
     */
    public static function quitarEmojis(string $texto): string
    {
        // solo emojis (no ° © ® ni otros símbolos normales)
        $texto = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2300}-\x{23FF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}]/u', '', $texto);
        $lineas = array_map(fn ($l) => rtrim(preg_replace('/ {2,}/', ' ', $l)), explode("\n", $texto));

        return implode("\n", $lineas);
    }

    /** Página pública (Angular) donde el cliente consulta su orden. */
    public static function enlaceOrden(OrdenReparacion $o): string
    {
        return rtrim(config('app.frontend_url'), '/').'/orden/'.$o->token;
    }

    public static function mensaje(Telefono $t, string $plantilla): string
    {
        $plantilla = static::conMotivo($plantilla, ! $t->entregado && $t->resultado === Telefono::NO_QUEDO ? (string) $t->motivo_no_quedo : '');

        return strtr($plantilla, [
            '{locatario}' => $t->locatario->nombre,
            '{modelo}' => $t->modelo,
            '{trabajo}' => $t->trabajo,
            '{total}' => dinero($t->total),
            '{saldo}' => $t->saldo > 0 ? "\nSaldo pendiente: ".dinero($t->saldo) : '',
            '{adeudo}' => dinero($t->saldo),
            '{motivo}' => (string) $t->motivo_no_quedo,
            '{taller}' => $t->taller?->nombre ?? '',
        ]);
    }

    /**
     * El motivo siempre llega: si el texto guardado en Configuración no trae {motivo}, se agrega antes del nombre del taller;
     * si no hay motivo, se quita el renglón "Motivo: {motivo}" para que no quede vacío.
     */
    public static function conMotivo(string $plantilla, string $motivo): string
    {
        if (trim($motivo) === '') {
            return preg_replace('/^[^\n]*\{motivo\}[^\n]*\n?/m', '', $plantilla);
        }
        if (! str_contains($plantilla, '{motivo}')) {
            return str_contains($plantilla, "\n{taller}")
                ? str_replace("\n{taller}", "\nMotivo: {motivo}\n{taller}", $plantilla)
                : $plantilla."\nMotivo: {motivo}";
        }

        return $plantilla;
    }

    /** Mensaje para un cliente final sobre su orden de servicio. */
    public static function mensajeOrden(OrdenReparacion $o, string $plantilla): string
    {
        if (in_array($o->estado, [OrdenReparacion::NO_QUEDO, OrdenReparacion::RECHAZADO], true)) {
            $plantilla = static::conMotivo($plantilla, (string) $o->motivo_rechazo);
        }

        return strtr($plantilla, [
            '{cliente}' => $o->cliente->nombre_completo,
            '{equipo}' => $o->equipo?->nombre ?? '',
            '{folio}' => (string) $o->folio,
            '{estatus}' => $o->estado_texto,
            '{motivo}' => (string) $o->motivo_rechazo,
            '{saldo}' => $o->saldo > 0 ? "\nResta por pagar: ".dinero($o->saldo) : '',
            '{enlace}' => static::enlaceOrden($o),
            '{taller}' => $o->taller?->nombre ?? '',
        ]);
    }

    /** Ticket de la orden (resumen de la nota de recepción) para mandarlo por WhatsApp. */
    public static function ticketOrden(OrdenReparacion $o, string $plantilla): string
    {
        $revision = collect(Personalizacion::revision($o->taller_id, $o->relationLoaded('equipo') && $o->equipo ? $o->equipo->tipo : $o->equipo()->withoutGlobalScopes()->value('tipo')))
            ->filter(fn ($texto, $clave) => isset($o->revision[$clave]))
            ->map(fn ($texto, $clave) => $texto.' '.($o->revision[$clave] === 'si' ? 'Sí' : 'No'))
            ->implode(', ');

        // varios teléfonos en la misma orden: van todos en el ticket y el total es de todos
        $grupo = $o->delGrupo();
        $varios = $grupo->count() > 1;
        $equipo = trim(($o->equipo?->nombre ?? '').' '.($o->equipo?->color ?? ''));
        if ($varios) {
            $equipo = $grupo->values()->map(fn (OrdenReparacion $g, $i) => "\n".($i + 1).') '
                .trim(($g->equipo?->nombre ?? '').' '.($g->equipo?->color ?? ''))
                ." (folio {$g->folio}) — {$g->falla_reportada} — ".dinero($g->total))->implode('');
        }

        return strtr($plantilla, [
            '{taller}' => $o->taller?->nombre ?? '',
            '{sucursal}' => $o->sucursal?->nombre ?? '',
            '{folio}' => (string) $o->folio,
            '{fecha}' => $o->created_at?->format('d/m/Y H:i') ?? '',
            '{cliente}' => $o->cliente->nombre_completo,
            '{equipo}' => $equipo,
            '{falla}' => $varios ? 'la de cada teléfono, arriba' : $o->falla_reportada,
            '{revision}' => $revision !== '' ? $revision : '—',
            '{total}' => dinero($grupo->sum('total')),
            '{anticipo}' => dinero($grupo->sum(fn ($g) => (float) $g->pagado)),
            '{resta}' => dinero(max(0, $grupo->sum('saldo'))),
            '{estatus}' => $o->estado_texto,
            '{enlace}' => static::enlaceOrden($o),
            '{pdf}' => route('orden.pdf', $o->token),
        ]);
    }

    /** Enlace para avisar del estatus actual de una orden. */
    public static function avisoOrden(OrdenReparacion $o): string
    {
        $plantilla = match ($o->estado) {
            OrdenReparacion::LISTO => Ajuste::valor('mensaje_orden_listo', Ajuste::MENSAJE_ORDEN_LISTO),
            OrdenReparacion::NO_QUEDO => Ajuste::valor('mensaje_orden_no_quedo', Ajuste::MENSAJE_ORDEN_NO_QUEDO),
            OrdenReparacion::RECHAZADO => Ajuste::MENSAJE_ORDEN_RECHAZADO,
            default => Ajuste::valor('mensaje_orden_estatus', Ajuste::MENSAJE_ORDEN_ESTATUS),
        };

        return static::link($o->cliente->telefono, static::mensajeOrden($o, $plantilla));
    }

    public static function enlaceTicketOrden(OrdenReparacion $o): string
    {
        $texto = static::ticketOrden($o, Ajuste::valor('ticket_whatsapp', Ajuste::TICKET_WHATSAPP));
        // mientras no firme de enterado, el ticket lleva el enlace para firmar
        if (! $o->firmado_at) {
            $texto .= "\n\nFirma de enterado aquí: ".Firmas::enlace('orden', $o);
        }

        return static::link($o->cliente->telefono, $texto);
    }

    /** Mensaje que pide al cliente firmar de enterado su nota (plantilla del taller). */
    public static function pedirFirma(?string $telefono, string $cliente, string $nota, ?string $taller, string $enlace): string
    {
        return static::link($telefono, static::llenar(Ajuste::valor('mensaje_pedir_firma', Ajuste::MENSAJE_PEDIR_FIRMA), [
            '{cliente}' => trim($cliente), '{nota}' => $nota, '{taller}' => (string) $taller, '{enlace}' => $enlace,
        ]));
    }

    /**
     * Llena una plantilla. Los renglones que quedan sin dato ("*Serie:* " vacío) no se mandan
     * y no quedan más de un renglón en blanco seguido.
     */
    public static function llenar(string $plantilla, array $valores): string
    {
        $valores = array_map('strval', $valores);
        $lineas = [];
        foreach (explode("\n", str_replace("\r\n", "\n", $plantilla)) as $linea) {
            $lleno = strtr($linea, $valores);
            $conVacio = (bool) array_filter($valores, fn ($v, $k) => trim($v) === '' && str_contains($linea, $k), ARRAY_FILTER_USE_BOTH);
            // "*Serie:* {serie}" sin serie: el renglón no se manda
            if ($conVacio && (trim($lleno) === '' || preg_match('/:\**\s*$/u', $lleno))) {
                continue;
            }
            $lineas[] = $lleno;
        }

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lineas)));
    }

    public static function enlaceTicketVenta(Venta $v): ?string
    {
        if (! $v->cliente_telefono) {
            return null;
        }
        $v->loadMissing('taller', 'detalles');
        $lineas = $v->detalles->map(fn ($d) => "{$d->cantidad} x {$d->nombre}  ".dinero($d->importe))->implode("\n");
        $texto = strtr(Ajuste::valor('ticket_venta_whatsapp', Ajuste::TICKET_VENTA_WHATSAPP), [
            '{taller}' => $v->taller?->nombre ?? '',
            '{folio}' => (string) $v->folio,
            '{fecha}' => $v->created_at->format('d/m/Y H:i'),
            '{cliente}' => $v->cliente_nombre ?: 'cliente',
            '{productos}' => $lineas,
            '{descuento}' => (float) $v->descuento > 0 ? "\nDescuento: -".dinero($v->descuento) : '',
            '{total}' => dinero($v->total),
            '{metodo}' => $v->formaDePago(),
            '{pie}' => Ajuste::valor('pie_ticket_venta', Ajuste::PIE_TICKET_VENTA),
            '{pdf}' => route('venta.pdf', $v->token),
        ]);

        return static::link($v->cliente_telefono, $texto);
    }

    /**
     * Aviso de LISTO o NO QUEDÓ según el estatus del teléfono; null si sigue en taller.
     * Ya entregado no se le dice que pase por él: si debe, solo se le recuerda pasar a liquidar.
     */
    public static function aviso(Telefono $t): ?string
    {
        if ($t->entregado) {
            return $t->saldo > 0
                ? static::link($t->locatario->whatsapp, static::mensaje($t, Ajuste::valor('mensaje_cobro', Ajuste::MENSAJE_COBRO)))
                : null;
        }
        $plantilla = match ($t->resultado) {
            Telefono::LISTO => Ajuste::valor('mensaje_listo', Ajuste::MENSAJE_LISTO),
            Telefono::NO_QUEDO => Ajuste::valor('mensaje_no_quedo', Ajuste::MENSAJE_NO_QUEDO),
            default => null,
        };

        return $plantilla === null ? null : static::link($t->locatario->whatsapp, static::mensaje($t, $plantilla));
    }

    /** Teléfonos ya entregados que el locatario todavía debe, más antiguos primero. */
    public static function entregadosQueDebe(Locatario $l): Collection
    {
        return $l->telefonos()->conSaldo()->where('entregado', true)->orderBy('fecha_recibido')->orderBy('id')->get();
    }

    /** Teléfonos del locatario que esperan a que los recoja: listos y los que no quedaron (se regresan). */
    public static function porEntregar(Locatario $l): Collection
    {
        return $l->telefonos()->where('entregado', false)->whereIn('resultado', [Telefono::LISTO, Telefono::NO_QUEDO])
            ->orderBy('fecha_recibido')->orderBy('id')->get();
    }

    /** Lista de lo que puede pasar a recoger y cuánto pagará al recogerlo. */
    public static function listaPorEntregar(Locatario $l, Collection $telefonos): string
    {
        $listos = $telefonos->where('resultado', Telefono::LISTO);
        $noQuedaron = $telefonos->where('resultado', Telefono::NO_QUEDO);
        $total = 0;
        $lineas = ["Hola {$l->nombre}", 'Estos equipos ya están para que pases a recogerlos:', ''];
        if ($listos->isNotEmpty()) {
            $lineas[] = '*Listos* ('.$listos->count().')';
            foreach ($listos as $t) {
                $total += $t->saldo;
                $lineas[] = '• '.$t->fecha_recibido->format('d/m').'  '.$t->modelo
                    .($t->trabajo !== '' ? " ({$t->trabajo})" : '').': '.($t->saldo > 0 ? dinero($t->saldo) : 'pagado');
            }
            $lineas[] = '';
        }
        if ($noQuedaron->isNotEmpty()) {
            $lineas[] = '*No quedaron, se regresan* ('.$noQuedaron->count().')';
            foreach ($noQuedaron as $t) {
                $total += $t->saldo;
                $lineas[] = '• '.$t->fecha_recibido->format('d/m').'  '.$t->modelo
                    .($t->motivo_no_quedo ? " ({$t->motivo_no_quedo})" : '').($t->saldo > 0 ? ': '.dinero($t->saldo) : '');
            }
            $lineas[] = '';
        }
        $lineas[] = $total > 0 ? '*Total a pagar al recoger: '.dinero($total).'*' : '*No hay nada que pagar.*';
        $lineas[] = '¡Gracias!';

        return implode("\n", $lineas);
    }

    /** Estado de cuenta del locatario: teléfonos entregados que debe y productos que se llevó a crédito. */
    public static function cuenta(Locatario $l, Collection $telefonos, float $aFavor, ?Collection $ventas = null): string
    {
        $total = 0;
        $lineas = ["Hola {$l->nombre}", 'Te comparto tu cuenta pendiente de pago:', ''];
        if ($telefonos->isNotEmpty()) {
            $lineas[] = '*Equipos entregados*';
            foreach ($telefonos as $t) {
                $total += $t->saldo;
                $linea = '• '.$t->fecha_recibido->format('d/m').'  '.$t->modelo
                    .($t->trabajo !== '' ? " ({$t->trabajo})" : '').': '.dinero($t->saldo);
                if ((float) $t->pagado > 0) {
                    $linea .= '  _(abonado '.dinero($t->pagado).')_';
                }
                $lineas[] = $linea;
            }
            $lineas[] = '';
        }
        if ($ventas && $ventas->isNotEmpty()) {
            $lineas[] = '*Productos a crédito*';
            foreach ($ventas as $v) {
                $total += $v->saldo;
                $productos = $v->detalles->filter(fn ($d) => $d->cantidad > $d->devuelto)
                    ->map(fn ($d) => ($d->cantidad - $d->devuelto).' '.$d->nombre)->implode(', ');
                $linea = '• '.$v->created_at->format('d/m').'  Venta '.$v->folio.' ('.$productos.'): '.dinero($v->saldo);
                if ((float) $v->pagado > 0) {
                    $linea .= '  _(abonado '.dinero($v->pagado).')_';
                }
                $lineas[] = $linea;
            }
            $lineas[] = '';
        }
        if ($aFavor > 0) {
            $lineas[] = 'Suma: '.dinero($total);
            $lineas[] = 'Tu saldo a favor: -'.dinero(min($aFavor, $total));
            $total = max(0, $total - $aFavor);
        }
        $lineas[] = '*Total a pagar: '.dinero($total).'*';
        $lineas[] = '¡Gracias!';

        return implode("\n", $lineas);
    }
}
