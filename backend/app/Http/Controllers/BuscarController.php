<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\OrdenReparacion;
use App\Models\RecepcionConsola;
use App\Models\Telefono;
use Illuminate\Http\Request;

/**
 * Buscador general de la barra de arriba: un folio, un nombre, un teléfono, un IMEI o una serie.
 * Solo busca en lo que el usuario puede ver; los scopes del taller y la sucursal se aplican solos.
 */
class BuscarController extends Controller
{
    private const POR_GRUPO = 5;

    public function __invoke(Request $r)
    {
        $q = trim((string) $r->query('q', ''));
        // un folio puede ser de un dígito; el texto pide al menos dos letras
        if (mb_strlen($q) < 2 && ! ctype_digit($q)) {
            return response()->json(['reparaciones' => [], 'telefonos' => [], 'clientes' => [], 'consolas' => []]);
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
        $folio = ctype_digit(ltrim($q, '#')) ? (int) ltrim($q, '#') : null;
        $u = $r->user();

        $res = ['reparaciones' => [], 'telefonos' => [], 'clientes' => [], 'consolas' => []];

        if ($u->can('ordenes.ver')) {
            $res['reparaciones'] = OrdenReparacion::query()
                ->with(['cliente:id,nombre,apellido,telefono', 'equipo:id,tipo,marca,modelo,imei'])
                ->where(function ($w) use ($like, $folio) {
                    if ($folio !== null) {
                        $w->orWhere('folio', $folio);
                    }
                    $w->orWhere('folio_provisional', 'like', $like)
                        ->orWhereHas('cliente', fn ($c) => $c->where('nombre', 'like', $like)->orWhere('apellido', 'like', $like)->orWhere('telefono', 'like', $like))
                        ->orWhereHas('equipo', fn ($e) => $e->where('imei', 'like', $like)->orWhere('modelo', 'like', $like));
                })
                ->latest('id')->limit(self::POR_GRUPO)->get()
                ->map(fn (OrdenReparacion $o) => [
                    'id' => $o->id,
                    'titulo' => 'Folio '.$o->folio.' · '.($o->cliente?->nombre_completo ?? 'Sin cliente'),
                    'detalle' => trim(($o->equipo?->nombre ?? '').($o->equipo?->imei ? ' · IMEI '.$o->equipo->imei : '')),
                    'estado' => $o->estado,
                ]);
        }

        if ($u->can('telefonos.ver')) {
            $res['telefonos'] = Telefono::query()
                ->with('locatario:id,nombre')
                ->where(function ($w) use ($like, $folio) {
                    if ($folio !== null) {
                        $w->orWhere('id', $folio);
                    }
                    $w->orWhere('imei', 'like', $like)->orWhere('serie', 'like', $like)->orWhere('modelo', 'like', $like)
                        ->orWhereHas('locatario', fn ($l) => $l->where('nombre', 'like', $like));
                })
                ->latest('id')->limit(self::POR_GRUPO)->get()
                ->map(fn (Telefono $t) => [
                    'id' => $t->id,
                    'titulo' => trim(($t->modelo ?: 'Teléfono').' · '.($t->locatario?->nombre ?? '')),
                    'detalle' => trim(($t->imei ? 'IMEI '.$t->imei : '').($t->serie ? ' Serie '.$t->serie : '').($t->trabajo ? ' · '.$t->trabajo : '')),
                    'estado' => $t->entregado ? 'ENTREGADO' : $t->resultado,
                ]);
        }

        if ($u->can('clientes.ver')) {
            $res['clientes'] = Cliente::query()
                ->where(fn ($w) => $w->where('nombre', 'like', $like)->orWhere('apellido', 'like', $like)
                    ->orWhere('telefono', 'like', $like)->orWhere('telefono2', 'like', $like))
                ->orderBy('nombre')->limit(self::POR_GRUPO)->get()
                ->map(fn (Cliente $c) => ['id' => $c->id, 'titulo' => $c->nombre_completo, 'detalle' => (string) $c->telefono]);
        }

        if ($u->can('consolas.ver')) {
            $res['consolas'] = RecepcionConsola::query()
                ->where(function ($w) use ($like, $folio) {
                    if ($folio !== null) {
                        $w->orWhere('folio', $folio);
                    }
                    $w->orWhere('cliente', 'like', $like)->orWhere('telefono', 'like', $like)
                        ->orWhere('serie', 'like', $like)->orWhere('modelo_color', 'like', $like);
                })
                ->latest('id')->limit(self::POR_GRUPO)->get()
                ->map(fn (RecepcionConsola $c) => [
                    'id' => $c->id,
                    'titulo' => 'Folio '.$c->folio.' · '.$c->cliente,
                    'detalle' => trim($c->modelo_color.($c->serie ? ' · Serie '.$c->serie : '')),
                    'estado' => $c->entregado_at ? 'ENTREGADO' : null,
                ]);
        }

        return response()->json($res);
    }
}
