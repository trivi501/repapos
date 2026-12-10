<?php

namespace App\Http\Controllers;

use App\Models\Ajuste;
use App\Models\RecepcionConsola;
use App\Support\Documentos;
use App\Support\Firmas;
use App\Support\Personalizacion;
use App\Support\WhatsApp;
use Illuminate\Http\Request;

/** Recepción de consolas: alta, entrega, nota en PDF (con firma) y el mensaje para el WhatsApp del cliente. */
class RecepcionConsolaController extends Controller
{
    /** Pie de la nota de antes de la personalización (se sigue leyendo si el taller no la ha cambiado). */
    public const PIE = 'consolas_pie';

    /** Campo del formulario que el taller puede obligar => [atributo, regla]. */
    private const OBLIGABLES = [
        'telefono' => ['telefono', 'required'], 'recibio' => ['recibio', 'required'], 'modelo_color' => ['modelo_color', 'required'],
        'serie' => ['serie', 'required'], 'monto' => ['monto', 'required'], 'anticipo' => ['anticipo', 'required'],
        'fecha_entrega' => ['fecha_entrega', 'required'], 'garantia' => ['garantia', 'required'],
        'entrega_con' => ['entrega_con', 'required'], 'observaciones' => ['observaciones', 'required'],
    ];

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

        return response()->json($lista->through(fn ($c) => $this->conEnlaces($c))->toArray() + ['pie' => Personalizacion::documento('consola')['pie']]);
    }

    private function validar(Request $r): array
    {
        $reglas = [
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
        ];
        // lo que el taller marcó como obligatorio en su formulario
        foreach (Personalizacion::reglas('consola', self::OBLIGABLES) as $atributo => $extra) {
            $reglas[$atributo] = [...$extra, ...array_diff($reglas[$atributo], ['nullable'])];
        }
        $d = Personalizacion::validar($r, 'consola', $reglas, ['anticipo.lte' => 'El anticipo no puede ser mayor que el monto.', 'required' => 'Falta: :attribute.'], [
            'telefono' => 'WhatsApp del cliente', 'modelo_color' => 'modelo y color', 'serie' => 'número de serie', 'recibio' => 'quién recibió',
            'entrega_con' => 'con qué se entrega', 'fecha_entrega' => 'fecha de entrega', 'garantia' => 'tiempo de garantía',
        ]);
        $d['monto'] ??= 0;
        $d['anticipo'] ??= 0;

        return $d;
    }

    public function store(Request $r)
    {
        $d = $this->validar($r);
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
        $consola->update($this->validar($r));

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

    /** El pie de la nota (redes, horario): ahora vive en la personalización del documento. */
    public function pie(Request $r)
    {
        $d = $r->validate(['pie' => ['nullable', 'string', 'max:600']]);
        $doc = Personalizacion::documento('consola');
        $doc['pie'] = trim($d['pie'] ?? '');
        Ajuste::poner('doc_consola', json_encode(Personalizacion::limpiarDocumento('consola', $doc), JSON_UNESCAPED_UNICODE));

        return response()->json(['message' => 'Pie de la nota guardado.']);
    }

    public function pdf(RecepcionConsola $consola)
    {
        return Documentos::pdfConsola($consola)->stream(Documentos::nombreConsola($consola));
    }

    /** El enlace que va en el WhatsApp: el cliente abre su nota sin entrar al sistema. */
    public function pdfPublico(string $token)
    {
        $c = RecepcionConsola::withoutGlobalScopes()->where('token', $token)->firstOrFail();

        return Documentos::pdfConsola($c)->stream(Documentos::nombreConsola($c));
    }

    private function folio(RecepcionConsola $c): string
    {
        return str_pad((string) $c->folio, 4, '0', STR_PAD_LEFT);
    }

    private function conEnlaces(RecepcionConsola $c): array
    {
        $firma = Firmas::enlace('consola', $c);

        return $c->toArray() + ['resta' => $c->resta, 'pdf_publico' => route('consola.pdf', $c->token),
            'whatsapp' => WhatsApp::link($c->telefono, $this->mensaje($c)), 'firma' => $firma, 'firma_imagen' => Firmas::imagen($c),
            'whatsapp_firma' => WhatsApp::pedirFirma($c->telefono, $c->cliente, 'nota de recepción folio '.$this->folio($c), $c->taller?->nombre, $firma)];
    }

    /** La nota en texto para el WhatsApp del cliente, con la plantilla del taller (los renglones sin dato no se mandan). */
    private function mensaje(RecepcionConsola $c): string
    {
        $c->loadMissing('taller');
        $texto = WhatsApp::llenar(Ajuste::valorDe($c->taller_id, 'mensaje_consola', Ajuste::MENSAJE_CONSOLA), [
            '{cliente}' => $c->cliente,
            '{taller}' => (string) $c->taller?->nombre,
            '{folio}' => $this->folio($c),
            '{fecha}' => $c->created_at->format('d/m/Y'),
            '{consola}' => (string) $c->modelo_color,
            '{serie}' => (string) $c->serie,
            '{servicio}' => $c->servicio,
            '{entrega_con}' => preg_replace('/\s*\n\s*/', ', ', trim((string) $c->entrega_con)),
            '{monto}' => (float) $c->monto > 0 ? dinero($c->monto) : '',
            '{anticipo}' => (float) $c->anticipo > 0 ? dinero($c->anticipo) : '',
            '{resta}' => (float) $c->anticipo > 0 ? dinero($c->resta) : '',
            '{fecha_entrega}' => $c->entregado_at ? 'entregada el '.$c->entregado_at->format('d/m/Y') : ($c->fecha_entrega?->format('d/m/Y') ?? ''),
            '{garantia}' => (string) $c->garantia,
            '{pdf}' => route('consola.pdf', $c->token),
        ]);
        if (! $c->firmado_at) {
            $texto .= "\nFirma de enterado aquí: ".Firmas::enlace('consola', $c);
        }

        return $texto;
    }
}
