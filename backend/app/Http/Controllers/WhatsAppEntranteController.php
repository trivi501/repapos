<?php

namespace App\Http\Controllers;

use App\Models\Ajuste;
use App\Models\Taller;
use App\Support\Autocontestador;
use App\Support\WhatsAppCloud;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Mensajes que llegan al WhatsApp del taller (Evolution API avisa aquí de cada uno).
 * Solo contesta cuando el cliente pregunta por una pieza ("¿tienen pantalla de moto g54?");
 * cualquier otra plática se deja para que la conteste una persona.
 * Si le pidió el modelo, el siguiente mensaje ("moto g54") se toma como respuesta a esa pregunta.
 */
class WhatsAppEntranteController extends Controller
{
    /** Máximo de respuestas automáticas a un mismo número por hora (para no ciclarse con otro bot). */
    private const POR_HORA = 10;

    public function evolution(Request $r, string $token)
    {
        $tallerId = strlen($token) >= 20
            ? Ajuste::withoutGlobalScopes()->where('clave', Autocontestador::WHATSAPP_TOKEN)->where('valor', $token)->value('taller_id')
            : null;
        abort_unless($tallerId, 404);

        $evento = str_replace('_', '.', strtolower((string) $r->input('event')));
        $datos = $r->input('data', []);
        // a veces llegan varios mensajes juntos
        $mensajes = isset($datos['key']) ? [$datos] : (array) ($datos['messages'] ?? []);
        if ($evento !== 'messages.upsert' || Ajuste::valorDe($tallerId, Autocontestador::WHATSAPP, '0') !== '1') {
            return response()->json(['ok' => true, 'contestados' => 0]);
        }

        $contestados = 0;
        Taller::$forzado = $tallerId;   // sin usuario conectado: todo lo que se lea o guarde es de este taller
        try {
            if ($r->filled('instance') && $r->input('instance') !== WhatsAppCloud::instancia()) {
                abort(404);
            }
            foreach ($mensajes as $m) {
                $contestados += $this->contestar($tallerId, (array) $m) ? 1 : 0;
            }
        } finally {
            Taller::$forzado = null;
        }

        return response()->json(['ok' => true, 'contestados' => $contestados]);
    }

    private function contestar(int $tallerId, array $m): bool
    {
        $key = (array) ($m['key'] ?? []);
        $jid = (string) ($key['remoteJid'] ?? '');
        if (($key['fromMe'] ?? false) || $jid === '' || str_ends_with($jid, '@g.us') || str_contains($jid, 'broadcast')) {
            return false;   // lo mandó el taller, es un grupo o un estado
        }
        $texto = trim((string) ($m['message']['conversation'] ?? $m['message']['extendedTextMessage']['text'] ?? ''));
        if ($texto === '' || mb_strlen($texto) > 300) {
            return false;
        }
        // número al que se contesta: con los contactos nuevos WhatsApp a veces manda un id (@lid) en vez del número
        $numero = str_ends_with($jid, '@s.whatsapp.net') ? strstr($jid, '@', true)
            : (string) (strstr((string) ($key['remoteJidAlt'] ?? $key['senderPn'] ?? ''), '@', true) ?: $jid);

        $pendiente = "autocontestador:{$tallerId}:{$numero}";
        $res = Autocontestador::responder($tallerId, $texto);
        if (! $res['pieza'] && ($antes = Cache::get($pendiente))) {
            // le habíamos pedido el modelo: "moto g54" completa "¿tienen pantalla?"
            $res = Autocontestador::responder($tallerId, "{$antes} {$texto}");
        }
        if (! $res['pieza']) {
            return false;   // no pregunta por una pieza: que conteste una persona
        }
        if ($res['vago']) {
            Cache::put($pendiente, $texto, now()->addMinutes(30));
        } else {
            Cache::forget($pendiente);
        }

        $limite = "autocontestador-envios:{$tallerId}:{$numero}";
        if (RateLimiter::tooManyAttempts($limite, self::POR_HORA)) {
            return false;
        }
        RateLimiter::hit($limite, 3600);

        try {
            return WhatsAppCloud::enviar($numero, $res['texto'])->estado === \App\Models\WhatsappMensaje::ENVIADO;
        } catch (Throwable $e) {
            Log::warning('Autocontestador: no se pudo contestar por WhatsApp', ['taller' => $tallerId, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
