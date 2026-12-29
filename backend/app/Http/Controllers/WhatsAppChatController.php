<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Locatario;
use App\Models\Sucursal;
use App\Models\WhatsappMensaje;
use App\Support\WhatsApp;
use App\Support\WhatsAppCloud;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Chats de WhatsApp, como en WhatsApp: la lista de conversaciones, cada conversación y responder.
 * Se ven los del número de la sucursal en la que se trabaja (o los del general, si no tiene propio).
 */
class WhatsAppChatController extends Controller
{
    /** Conversaciones, la más reciente arriba, con su último mensaje y cuántos no se han leído. */
    public function index(Request $r)
    {
        $linea = WhatsAppCloud::linea();
        $ultimos = WhatsappMensaje::deLinea($linea)->toBase()
            ->selectRaw('telefono, MAX(id) as ultimo_id, SUM(CASE WHEN direccion = ? AND leido_at IS NULL THEN 1 ELSE 0 END) as sin_leer', [WhatsappMensaje::ENTRANTE])
            ->groupBy('telefono');
        $chats = WhatsappMensaje::query()
            ->joinSub($ultimos, 'u', 'u.ultimo_id', '=', 'whatsapp_mensajes.id')
            ->orderByDesc('whatsapp_mensajes.id')
            ->limit(300)
            ->get(['whatsapp_mensajes.*', 'u.sin_leer']);

        $nombres = $this->nombres($chats->pluck('telefono')->all());
        $lista = $chats->map(fn (WhatsappMensaje $m) => [
            'telefono' => $m->telefono,
            'nombre' => $nombres[$m->telefono] ?? null,
            'ultimo' => ['texto' => $m->texto, 'direccion' => $m->direccion, 'estado' => $m->estado, 'fecha' => $m->created_at],
            'sin_leer' => (int) $m->sin_leer,
        ]);
        if ($r->filled('q')) {
            $q = mb_strtolower(trim((string) $r->input('q')));
            $digitos = preg_replace('/\D/', '', $q);
            $lista = $lista->filter(fn ($c) => str_contains(mb_strtolower((string) $c['nombre']), $q)
                || ($digitos !== '' && str_contains($c['telefono'], $digitos)));
        }

        return response()->json([
            'chats' => $lista->values(),
            'activa' => WhatsAppCloud::config($linea) !== null,
            // con el WhatsApp por QR llegan los mensajes; con Meta solo se ven los que se mandan
            'recibe' => WhatsAppCloud::proveedor($linea) === WhatsAppCloud::EVOLUTION,
            // nombre de la sucursal cuando el número es suyo (null = el general del taller)
            'sucursal' => $linea ? Sucursal::whereKey($linea)->value('nombre') : null,
        ]);
    }

    /** Los mensajes de una conversación (los últimos 300) y se marcan como leídos. */
    public function show(string $telefono)
    {
        $telefono = WhatsappMensaje::claveTelefono($telefono);
        $linea = WhatsAppCloud::linea();
        $mensajes = WhatsappMensaje::with('user:id,name')->deLinea($linea)->where('telefono', $telefono)
            ->latest('id')->limit(300)->get()->reverse()->values();
        WhatsappMensaje::deLinea($linea)->where('telefono', $telefono)->where('direccion', WhatsappMensaje::ENTRANTE)
            ->whereNull('leido_at')->update(['leido_at' => now()]);

        return response()->json([
            'telefono' => $telefono,
            'nombre' => $this->nombres([$telefono])[$telefono] ?? null,
            'mensajes' => $mensajes->map(fn (WhatsappMensaje $m) => [
                'id' => $m->id, 'direccion' => $m->direccion, 'texto' => $m->texto, 'estado' => $m->estado,
                'error' => $m->error, 'fecha' => $m->created_at, 'usuario' => $m->user?->name,
            ]),
        ]);
    }

    /** Responder desde el chat (o escribirle a un número nuevo). */
    public function responder(Request $r, string $telefono)
    {
        $d = $r->validate(['texto' => ['required', 'string', 'max:4096']]);
        $linea = WhatsAppCloud::linea();
        if (! WhatsAppCloud::config($linea)) {
            return response()->json(['message' => 'El envío directo de WhatsApp no está activo: actívalo en Ajustes → WhatsApp → Conexión.'], 422);
        }
        $numero = WhatsApp::numero($telefono);
        if (! $numero || strlen($numero) < 11) {
            return response()->json(['message' => 'Ese número no es válido: escribe los 10 dígitos.'], 422);
        }
        $m = WhatsAppCloud::enviar($numero, trim($d['texto']), $linea);
        if ($m->estado !== WhatsappMensaje::ENVIADO) {
            return response()->json(['message' => "No se envió: {$m->error}"], 422);
        }

        return response()->json(['message' => 'Enviado.', 'telefono' => $m->telefono], 201);
    }

    /** Vuelve a pedir a Evolution que avise de los mensajes que llegan (si los chats no se llenan). */
    public function recibir()
    {
        $linea = WhatsAppCloud::linea();
        if (! WhatsAppCloud::config($linea) || WhatsAppCloud::proveedor($linea) !== WhatsAppCloud::EVOLUTION) {
            return response()->json(['message' => 'Para recibir mensajes aquí, vincula el WhatsApp con código QR (Evolution API) y actívalo.'], 422);
        }
        try {
            AutocontestadorController::prenderAviso($linea);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Listo: los mensajes que lleguen a este WhatsApp aparecerán aquí.']);
    }

    /**
     * Nombre de cada número: el de un locatario o cliente con ese teléfono, si no, como se llama en WhatsApp.
     *
     * @param  string[]  $telefonos
     * @return array<string, string>
     */
    private function nombres(array $telefonos): array
    {
        if (! $telefonos) {
            return [];
        }
        $clave = fn (?string $t) => ($n = WhatsApp::numero($t)) ? WhatsappMensaje::claveTelefono($n) : null;
        // los 10 dígitos de cada número, para buscarlos en locatarios y clientes
        $diez = array_map(fn ($t) => substr($t, -10), $telefonos);

        $nombres = [];
        WhatsappMensaje::whereIn('telefono', $telefonos)->where('direccion', WhatsappMensaje::ENTRANTE)->whereNotNull('nombre')
            ->orderBy('id')->get(['telefono', 'nombre'])
            ->each(function ($m) use (&$nombres) { $nombres[$m->telefono] = $m->nombre; });
        Cliente::where(fn ($q) => $q->whereIn(DB::raw('SUBSTR(telefono, -10)'), $diez)->orWhereIn(DB::raw('SUBSTR(telefono2, -10)'), $diez))
            ->get(['nombre', 'apellido', 'telefono', 'telefono2'])
            ->each(function ($c) use (&$nombres, $clave) {
                foreach ([$c->telefono, $c->telefono2] as $t) {
                    if ($k = $clave($t)) {
                        $nombres[$k] = trim("{$c->nombre} {$c->apellido}");
                    }
                }
            });
        Locatario::whereIn(DB::raw('SUBSTR(whatsapp, -10)'), $diez)->get(['nombre', 'whatsapp'])
            ->each(function ($l) use (&$nombres, $clave) {
                if ($k = $clave($l->whatsapp)) {
                    $nombres[$k] = $l->nombre;
                }
            });

        return array_intersect_key($nombres, array_flip($telefonos));
    }
}
