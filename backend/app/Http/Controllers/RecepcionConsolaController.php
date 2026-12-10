<?php

namespace App\Http\Controllers;

use App\Models\Ajuste;
use App\Models\RecepcionConsola;
use App\Support\Firmas;
use App\Support\WhatsApp;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/** Recepción de consolas: alta, entrega, nota en PDF (con firma) y el mensaje para el WhatsApp del cliente. */
class RecepcionConsolaController extends Controller
{
    /** Texto libre al pie de la nota (redes sociales, dirección, horario). */
    public const PIE = 'consolas_pie';

    public function index(Request $r)
    {
        $q = trim((string) $r->input('q'));
        $lista = RecepcionConsola::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('cliente', 'like', "%{$q}%")->orWhere('telefono', 'like', "%{$q}%")
                ->orWhere('modelo_color', 'like', "%{$q}%")->orWhere('serie', 'like', "%{$q}%")
                ->orWhere('folio', ltrim($q, '0#') === '' ? -1 : (int) ltrim($q, '0#'))))
            ->when($r->input('estado') === 'pendientes', fn ($w) => $w->whereNull('entregado_at'))
            ->when($r->input('estado') === 'entregadas', fn ($w) => $w->whereNotNull('entregado_at'))
            ->latest('id')->paginate(50);

        return response()->json($lista->through(fn ($c) => $this->conEnlaces($c))->toArray() +['pie' => Ajuste::valor(self::PIE, '')]);
    }

    private function validar(Request $r): array
    {
        return $r->validate([
            'cliente' => ['required', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'servicio' => ['required', 'string', 'max:500'],
            'modelo_color' => ['nullable', 'string', 'max:150'],
            'serie' => ['nullable', 'string', 'max:100'],
            'monto' => ['nullable', 'numeric', 'min:0'],
            'anticipo' => ['nullable', 'numeric', 'min:0', 'lte:monto'],
            'recibio' => ['nullable', 'string', 'max:100'],
            'entrega_con' => ['nullable', 'string', 'max:2000'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'fecha_entrega' => ['nullable', 'date'],
            'garantia' => ['nullable', 'string', 'max:60'],
        ], ['anticipo.lte' => 'El anticipo no puede ser mayor que el monto.']);
    }

    public function store(Request $r)
    {
        $d = $this->validar($r);
        $d['monto'] ??= 0;
        $d['anticipo'] ??= 0;
        $d['recibio'] = trim($d['recibio'] ?? '') ?: $r->user()->name;
        $c = new RecepcionConsola($d);
        $c->user_id = $r->user()->id;
        $c->save();

        return response()->json(['message' => "Consola recibida con folio {$this->folio($c)}.", 'recepcion' => $this->conEnlaces($c->fresh())], 201);
    }

    public function show(RecepcionConsola $consola)
    {
        return response()->json($this->conEnlaces($consola));
    }

    public function update(Request $r, RecepcionConsola $consola)
    {
        $d = $this->validar($r);
        $d['monto'] ??= 0;
        $d['anticipo'] ??= 0;
        $consola->update($d);

        return response()->json(['message' => 'Recepción actualizada.', 'recepcion' => $this->conEnlaces($consola->fresh())]);
    }

    /** Marca la consola como entregada (o lo deshace). */
    public function entregar(Request $r, RecepcionConsola $consola)
    {
        $d = $r->validate(['entregada' => ['required', 'boolean'], 'garantia' => ['nullable', 'string', 'max:60']]);
        $consola->entregado_at = $d['entregada'] ? now() : null;
        $consola->entrego = $d['entregada'] ? $r->user()->name : null;
        if (array_key_exists('garantia', $d) && $d['garantia'] !== null) {
            $consola->garantia = $d['garantia'];
        }
        $consola->save();

        return response()->json(['message' => $d['entregada'] ? "Folio {$this->folio($consola)} entregado." : 'Se quitó la entrega.',
            'recepcion' => $this->conEnlaces($consola->fresh())]);
    }

    public function destroy(RecepcionConsola $consola)
    {
        $consola->delete();

        return response()->json(null, 204);
    }

    public function pie(Request $r)
    {
        $d = $r->validate(['pie' => ['nullable', 'string', 'max:500']]);
        Ajuste::poner(self::PIE, trim($d['pie'] ?? ''));

        return response()->json(['message' => 'Pie de la nota guardado.']);
    }

    public function pdf(RecepcionConsola $consola)
    {
        return $this->documento($consola)->stream($this->archivo($consola));
    }

    /** El enlace que va en el WhatsApp: el cliente abre su nota sin entrar al sistema. */
    public function pdfPublico(string $token)
    {
        $c = RecepcionConsola::withoutGlobalScopes()->where('token', $token)->firstOrFail();

        return $this->documento($c)->stream($this->archivo($c));
    }

    private function folio(RecepcionConsola $c): string
    {
        return str_pad((string) $c->folio, 4, '0', STR_PAD_LEFT);
    }

    private function archivo(RecepcionConsola $c): string
    {
        return 'consola-'.$this->folio($c).'.pdf';
    }

    private function documento(RecepcionConsola $c): \Barryvdh\DomPDF\PDF
    {
        $c->loadMissing('taller');
        $c->setRelation('sucursal', $c->sucursal()->withoutGlobalScopes()->first());

        return Pdf::loadView('pdf.consola', [
            'c' => $c,
            'folio' => $this->folio($c),
            'logo' => $c->taller->logoDataUri(),
            'pie' => Ajuste::valorDe($c->taller_id, self::PIE, ''),
            'firma' => Firmas::imagen($c),
        ])->setOption('isFontSubsettingEnabled', true)->setPaper('letter');
    }

    private function conEnlaces(RecepcionConsola $c): array
    {
        $firma = Firmas::enlace('consola', $c);

        return $c->toArray() + ['resta' => $c->resta, 'pdf_publico' => route('consola.pdf', $c->token),
            'whatsapp' => WhatsApp::link($c->telefono, $this->mensaje($c)), 'firma' => $firma, 'firma_imagen' => Firmas::imagen($c),
            'whatsapp_firma' => WhatsApp::pedirFirma($c->telefono, $c->cliente, 'nota de recepción folio '.$this->folio($c), $c->taller?->nombre, $firma)];
    }

    /** La nota en texto, para el WhatsApp del cliente, con el enlace al PDF. */
    private function mensaje(RecepcionConsola $c): string
    {
        $c->loadMissing('taller');
        $l = ['Hola '.$c->cliente.', '.($c->entregado_at ? 'gracias por tu visita' : 'recibimos tu consola').($c->taller?->nombre ? ' en *'.$c->taller->nombre.'*' : '').'.', ''];
        $l[] = '*Folio:* '.$this->folio($c);
        $l[] = '*Fecha:* '.$c->created_at->format('d/m/Y');
        if ($c->modelo_color) {
            $l[] = '*Consola:* '.$c->modelo_color.($c->serie ? " (serie {$c->serie})" : '');
        } elseif ($c->serie) {
            $l[] = '*No. de serie:* '.$c->serie;
        }
        $l[] = '*Servicio:* '.$c->servicio;
        if ($c->entrega_con) {
            $l[] = '*Se entrega con:* '.preg_replace('/\s*\n\s*/', ', ', trim($c->entrega_con));
        }
        if ((float) $c->monto > 0) {
            $l[] = '*Monto:* '.dinero($c->monto).((float) $c->anticipo > 0 ? ' · Anticipo: '.dinero($c->anticipo).' · Resta: '.dinero($c->resta) : '');
        }
        if ($c->entregado_at) {
            $l[] = '*Entregada:* '.$c->entregado_at->format('d/m/Y');
        } elseif ($c->fecha_entrega) {
            $l[] = '*Fecha de entrega:* '.$c->fecha_entrega->format('d/m/Y');
        }
        if ($c->garantia) {
            $l[] = '*Garantía:* '.$c->garantia;
        }
        $l[] = '';
        $l[] = 'Tu nota en PDF: '.route('consola.pdf', $c->token);
        if (! $c->firmado_at) {
            $l[] = 'Firma de enterado aquí: '.Firmas::enlace('consola', $c);
        }

        return implode("\n", $l);
    }
}
