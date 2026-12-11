<?php

namespace App\Support;

use App\Models\Ajuste;
use App\Models\OrdenReparacion;
use App\Models\RecepcionConsola;
use App\Models\Venta;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * PDF del comprobante de una orden, de la nota de consolas y del ticket de una venta.
 * Se usan dentro del sistema y en los enlaces públicos que se mandan por WhatsApp,
 * por eso los textos y la personalización se leen del taller del documento (no del usuario conectado).
 */
class Documentos
{
    /** Personalización que se está probando en la vista previa (sin guardar): documento => valores. */
    public static array $vistaPrevia = [];

    public static function nombreOrden(OrdenReparacion $o): string
    {
        return 'orden-'.str_pad($o->folio, 4, '0', STR_PAD_LEFT).'.pdf';
    }

    public static function nombreVenta(Venta $v): string
    {
        return 'ticket-'.str_pad($v->folio, 5, '0', STR_PAD_LEFT).'.pdf';
    }

    public static function nombreConsola(RecepcionConsola $c): string
    {
        return 'consola-'.str_pad((string) $c->folio, 4, '0', STR_PAD_LEFT).'.pdf';
    }

    /** Cómo se ve el documento en ese taller (o lo que se está probando en la vista previa). */
    public static function config(string $doc, int $tallerId): array
    {
        if (isset(static::$vistaPrevia[$doc])) {
            return Personalizacion::limpiarDocumento($doc, static::$vistaPrevia[$doc]);
        }

        return Personalizacion::documento($doc, $tallerId);
    }

    /** Plantilla según el diseño que eligió el taller (moderno o el clásico de antes). */
    private static function vista(array $doc, string $nombre): string
    {
        return ($doc['diseno'] === 'clasico' ? 'pdf.clasico.' : 'pdf.').$nombre;
    }

    public static function pdfOrden(OrdenReparacion $o): \Barryvdh\DomPDF\PDF
    {
        $o->loadMissing(['cliente' => fn ($q) => $q->withoutGlobalScopes(), 'equipo' => fn ($q) => $q->withoutGlobalScopes(), 'taller']);
        $o->setRelation('sucursal', $o->sucursal()->withoutGlobalScopes()->first());
        $enlace = WhatsApp::enlaceOrden($o);
        $doc = static::config('orden', $o->taller_id);
        $grupo = $o->delGrupo();
        $datos = [
            'orden' => $o,
            'grupo' => $grupo,
            'doc' => $doc,
            'logo' => $doc['mostrar']['logo'] ? $o->taller->logoDataUri() : null,
            'qr' => Qr::dataUri($enlace, 200),
            'enlace' => $enlace,
            // cláusulas propias de la nota; si no puso, las de Configuración
            'terminos' => $doc['clausulas'] !== '' ? $doc['clausulas'] : Ajuste::valorDe($o->taller_id, 'terminos_orden', Ajuste::TERMINOS_ORDEN),
            'aviso' => Ajuste::valorDe($o->taller_id, 'aviso_recoger', Ajuste::AVISO_RECOGER),
            'firma' => Firmas::imagen($o),
            'revision' => Personalizacion::revision($o->taller_id, $o->equipo?->tipo),
            'fisico' => Personalizacion::fisico($o->taller_id, $o->equipo?->tipo),
            'extras' => Personalizacion::extrasParaNota('orden', $o->extras, $o->taller_id),
            'e' => $doc['etiquetas'],
        ];
        $ticket = in_array($doc['papel'], ['ticket80', 'ticket58'], true);
        $datos['s'] = Personalizacion::estilo($doc, $ticket ? 'mono' : 'sans');
        // en ticket el largo crece con lo que lleva
        $alto = 150 + 6 * $grupo->count() + 5 * count($datos['extras'])
            + ($doc['mostrar']['clausulas'] ? 4.2 * mb_strlen($datos['terminos']) / ($doc['papel'] === 'ticket58' ? 34 : 48) : 0)
            + ($doc['mostrar']['revision'] ? 18 : 0) + ($doc['mostrar']['fisico'] && $o->estado_fisico ? 4 * count($o->estado_fisico) : 0) + ($doc['mostrar']['qr'] ? 32 : 0) + ($datos['logo'] ? 20 * $datos['s']['logo'] : 0)
            + 4.2 * mb_strlen($doc['texto']) / ($doc['papel'] === 'ticket58' ? 34 : 48) + 4 * substr_count($doc['texto'].$doc['encabezado'], "\n");
        // el diseño moderno lleva títulos de sección y cajas: un poco más largo
        $alto = ($alto + ($doc['diseno'] === 'moderno' ? 28 : 0)) * $datos['s']['k'];

        return Pdf::loadView(static::vista($doc, $ticket ? 'orden-ticket' : 'orden'), $datos)
            ->setOption('isFontSubsettingEnabled', true)   // solo las letras usadas: PDF ligero para WhatsApp
            ->setPaper(Personalizacion::papel($doc['papel'], $alto));
    }

    public static function pdfConsola(RecepcionConsola $c): \Barryvdh\DomPDF\PDF
    {
        $c->loadMissing('taller');
        $c->setRelation('sucursal', $c->sucursal()->withoutGlobalScopes()->first());
        $doc = static::config('consola', $c->taller_id);

        return Pdf::loadView(static::vista($doc, 'consola'), [
            'c' => $c,
            'doc' => $doc,
            'folio' => str_pad((string) $c->folio, 4, '0', STR_PAD_LEFT),
            'logo' => $doc['mostrar']['logo'] ? $c->taller->logoDataUri() : null,
            'pie' => $doc['pie'],
            'e' => $doc['etiquetas'],
            's' => Personalizacion::estilo($doc, 'sans'),
            'firma' => Firmas::imagen($c),
            'extras' => Personalizacion::extrasParaNota('consola', $c->extras, $c->taller_id),
            'chica' => $doc['papel'] === 'media_carta',
        ])->setOption('isFontSubsettingEnabled', true)->setPaper(Personalizacion::papel($doc['papel']));
    }

    public static function pdfVenta(Venta $v): \Barryvdh\DomPDF\PDF
    {
        $v->loadMissing('detalles', 'taller', 'user');
        $v->setRelation('sucursal', $v->sucursal()->withoutGlobalScopes()->first());
        $doc = static::config('venta', $v->taller_id);
        $logo = $doc['mostrar']['logo'] ? $v->taller->logoDataUri() : null;
        $angosto = $doc['papel'] === 'ticket58';
        // el largo crece con los productos (y en 58 mm los nombres ocupan más renglones)
        $s = Personalizacion::estilo($doc, 'mono');
        $porRenglon = $angosto ? 34 : 48;
        $alto = (95 + ($angosto ? 13 : 9) * $v->detalles->count() + ($logo ? 22 * $s['logo'] : 0) + ((float) $v->descuento > 0 ? 8 : 0)
            + 4 * (substr_count($doc['encabezado'].$doc['clausulas'].$doc['texto'], "\n") + ($doc['encabezado'] !== '' ? 1 : 0))
            + 4.2 * (mb_strlen($doc['clausulas']) + mb_strlen($doc['texto'])) / $porRenglon
            + ($doc['diseno'] === 'moderno' ? 12 + 3 * $v->detalles->count() : 0)) * $s['k'];

        return Pdf::loadView(static::vista($doc, 'venta'), [
            'venta' => $v,
            'doc' => $doc,
            'logo' => $logo,
            'angosto' => $angosto,
            'e' => $doc['etiquetas'],
            's' => $s,
            'pie' => trim(Ajuste::valorDe($v->taller_id, 'pie_ticket_venta', Ajuste::PIE_TICKET_VENTA)."\n".$doc['pie']),
        ])->setOption('isFontSubsettingEnabled', true)
            ->setPaper(Personalizacion::papel($doc['papel'], $alto));
    }
}
