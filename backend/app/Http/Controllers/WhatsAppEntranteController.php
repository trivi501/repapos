<?php

namespace App\Http\Controllers;

use App\Models\Ajuste;
use App\Models\Taller;
use App\Models\WhatsappMensaje;
use App\Support\Autocontestador;
use App\Support\BuscadorPiezas;
use App\Support\WhatsAppCloud;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Mensajes que llegan al WhatsApp del taller (Evolution API avisa aquí de cada uno).
 * Contesta cuando el cliente saluda ("hola": le pide la pieza y el modelo, una vez al día), pregunta por una pieza
 * ("tienen pantalla de moto g54", con o sin signos) o manda directo un modelo que hay en inventario ("moto g54").
 * Cualquier otra plática se deja para que la conteste una persona.
 * Después del saludo o de pedirle el modelo, el siguiente mensaje ("moto g54") se toma como respuesta.
 */
class WhatsAppEntranteController extends Controller
{
    /** Máximo de respuestas automáticas a un mismo número por hora (para no ciclarse con otro bot). */
    private const POR_HORA = 20;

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
        if ($evento !== 'messages.upsert') {
            return response()->json(['ok' => true, 'contestados' => 0]);
        }
        $bot = Ajuste::valorDe($tallerId, Autocontestador::WHATSAPP, '0') === '1';

        $contestados = 0;
        Taller::$forzado = $tallerId;   // sin usuario conectado: todo lo que se lea o guarde es de este taller
        try {
            $linea = $this->linea($tallerId, $r->input('instance'));
            foreach ($mensajes as $m) {
                // todo se guarda para los chats; el autocontestador solo contesta si está prendido
                if ($this->guardar((array) $m, $linea) && $bot) {
                    $contestados += $this->contestar($tallerId, (array) $m, $linea) ? 1 : 0;
                }
            }
        } finally {
            Taller::$forzado = null;
        }

        return response()->json(['ok' => true, 'contestados' => $contestados]);
    }

    /** A qué número del taller llegó: el general (null) o el propio de una sucursal. */
    private function linea(int $tallerId, mixed $instancia): ?int
    {
        if (blank($instancia)) {
            return null;
        }
        foreach (WhatsAppCloud::lineas($tallerId) as $linea) {
            if ($instancia === WhatsAppCloud::instancia($linea)) {
                return $linea;
            }
        }
        abort(404);
    }

    /**
     * Guarda el mensaje en los chats: el que llega y el que se mandó desde el teléfono del taller (los que manda
     * el sistema ya están guardados y Evolution los vuelve a avisar: se reconocen por su id).
     * Regresa true si es un mensaje nuevo que llegó de un cliente (no de grupos ni estados).
     */
    private function guardar(array $m, ?int $linea): bool
    {
        $key = (array) ($m['key'] ?? []);
        $jid = (string) ($key['remoteJid'] ?? '');
        $id = (string) ($key['id'] ?? '');
        if ($jid === '' || str_ends_with($jid, '@g.us') || str_contains($jid, 'broadcast')) {
            return false;
        }
        if ($id !== '' && WhatsappMensaje::deLinea($linea)->where('meta_id', $id)->exists()) {
            return false;   // ya estaba (lo mandó el sistema, o Evolution avisó dos veces)
        }
        $numero = $this->numero($key);
        $texto = $this->texto((array) ($m['message'] ?? []));
        if ($numero === '' || $texto === '') {
            return false;
        }
        $deMi = (bool) ($key['fromMe'] ?? false);
        WhatsappMensaje::create([
            'sucursal_id' => $linea,
            'telefono' => WhatsappMensaje::claveTelefono($numero),
            'direccion' => $deMi ? WhatsappMensaje::SALIENTE : WhatsappMensaje::ENTRANTE,
            'nombre' => $deMi ? null : (mb_substr(trim((string) ($m['pushName'] ?? '')), 0, 100) ?: null),
            'tipo' => WhatsappMensaje::TEXTO, 'texto' => $texto,
            'estado' => $deMi ? WhatsappMensaje::ENVIADO : WhatsappMensaje::RECIBIDO,
            'meta_id' => $id !== '' ? $id : null,
            'leido_at' => $deMi ? now() : null,
        ]);

        return ! $deMi;
    }

    /** Número del chat: con los contactos nuevos WhatsApp a veces manda un id (@lid) en vez del número. */
    private function numero(array $key): string
    {
        $jid = (string) ($key['remoteJid'] ?? '');

        return str_ends_with($jid, '@s.whatsapp.net') ? (string) strstr($jid, '@', true)
            : (string) (strstr((string) ($key['remoteJidAlt'] ?? $key['senderPn'] ?? ''), '@', true) ?: $jid);
    }

    /** El texto del mensaje; fotos, audios y demás se guardan como una etiqueta (con su pie de foto si trae). */
    private function texto(array $msg): string
    {
        $texto = trim((string) ($msg['conversation'] ?? $msg['extendedTextMessage']['text'] ?? ''));
        if ($texto !== '') {
            return $texto;
        }
        foreach ([
            'imageMessage' => '[Foto]', 'videoMessage' => '[Video]', 'audioMessage' => '[Audio]', 'documentMessage' => '[Documento]',
            'stickerMessage' => '[Sticker]', 'locationMessage' => '[Ubicación]', 'contactMessage' => '[Contacto]',
        ] as $tipo => $etiqueta) {
            if (isset($msg[$tipo])) {
                $pie = trim((string) ($msg[$tipo]['caption'] ?? $msg[$tipo]['fileName'] ?? ''));

                return $pie !== '' ? "{$etiqueta} {$pie}" : $etiqueta;
            }
        }

        return '';
    }

    /**
     * Completa el mensaje con lo que ya se habló, para volver a cotizar:
     * - pidió pantalla del G54 y ahora manda "y moto g84" => pantalla moto g84;
     * - y ahora pregunta "y la batería" => batería moto g54.
     * Si así no sale nada seguro pero el mensaje solo sí ("control game sir" después de pantallas), se usa el mensaje solo.
     */
    private function conLoQueYaDijo(int $tallerId, string $texto, array $res, array $antes): array
    {
        $completo = null;
        if (! $res['pieza'] && $res['modelo'] !== '' && $antes['pieza']) {
            $completo = "{$antes['pieza']} {$texto}";
        } elseif ($res['pieza'] && $res['modelo'] === '' && $antes['equipo']) {
            $completo = "{$texto} {$antes['equipo']}";
        }
        if ($completo === null) {
            return $res;
        }
        $otro = Autocontestador::responder($tallerId, $completo);
        $seguro = fn ($x) => ($x['resultados'][0]['puntos'] ?? 0) >= Autocontestador::SEGURO;

        return $seguro($otro) || ! $seguro($res) ? $otro : $res;
    }

    private function contestar(int $tallerId, array $m, ?int $linea): bool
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

        $pendiente = "autocontestador:{$tallerId}:{$linea}:{$numero}";
        $res = Autocontestador::responder($tallerId, $texto);
        if ($res['saludo']) {
            // "hola": se le saluda y se le pide la pieza, una vez al día por número (no en cada "hola")
            $saludado = "autocontestador-saludo:{$tallerId}:{$linea}:{$numero}";
            if (Cache::has($saludado)) {
                return false;
            }
            Cache::put($saludado, true, now()->addHours(12));
            Cache::put($pendiente, ['pieza' => null, 'equipo' => null], now()->addMinutes(30));
        } else {
            // de qué se está hablando (30 minutos): la última pieza y el último equipo que pidió
            $antes = Cache::get($pendiente);
            $platica = is_array($antes) || $antes !== null;
            $antes = is_array($antes) ? $antes : ['pieza' => null, 'equipo' => null];
            if ($platica) {
                $res = $this->conLoQueYaDijo($tallerId, $texto, $res, $antes);
            }
            // contesta si pregunta por una pieza, si ya está en plática y manda otro modelo, o si manda directo
            // algo que tenemos en inventario ("moto g54", "game sir"); lo demás lo contesta una persona
            $contesta = $res['pieza'] || ($res['modelo'] !== ''
                && ($platica || (($res['resultados'][0]['puntos'] ?? 0) >= Autocontestador::SEGURO
                    && BuscadorPiezas::palabrasUtiles($texto) <= 6)));
            if (! $contesta) {
                return false;
            }
            Cache::put($pendiente, [
                'pieza' => $res['pieza'] ?? $antes['pieza'],
                'equipo' => $res['modelo'] !== '' ? trim(($res['marca'] ?? '').' '.$res['modelo']) : $antes['equipo'],
            ], now()->addMinutes(30));
        }

        $limite = "autocontestador-envios:{$tallerId}:{$numero}";
        if (RateLimiter::tooManyAttempts($limite, self::POR_HORA)) {
            return false;
        }
        RateLimiter::hit($limite, 3600);

        try {
            return WhatsAppCloud::enviar($numero, $res['texto'], $linea)->estado === \App\Models\WhatsappMensaje::ENVIADO;
        } catch (Throwable $e) {
            Log::warning('Autocontestador: no se pudo contestar por WhatsApp', ['taller' => $tallerId, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
