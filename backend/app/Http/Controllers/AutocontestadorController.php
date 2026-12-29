<?php

namespace App\Http\Controllers;

use App\Models\Ajuste;
use App\Models\Taller;
use App\Support\Autocontestador;
use App\Support\WhatsAppCloud;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Ajustes del autocontestador de piezas y su página pública ("¿tienen pantalla de moto g54?").
 * La página pública se abre con un enlace con código largo; al apagarla el código se borra.
 */
class AutocontestadorController extends Controller
{
    public function show()
    {
        return response()->json($this->estado());
    }

    public function update(Request $r)
    {
        $d = $r->validate(['precio' => ['required', 'boolean'], 'publico' => ['required', 'boolean'], 'nuevo_enlace' => ['nullable', 'boolean'], 'whatsapp' => ['nullable', 'boolean']]);
        if ($r->has('whatsapp') && ($error = $this->whatsapp($r->user()->taller_id, $r->boolean('whatsapp')))) {
            return response()->json(['message' => $error], 422);
        }
        Ajuste::poner(Autocontestador::PRECIO, $d['precio'] ? '1' : '0');
        $token = Ajuste::valor(Autocontestador::TOKEN);
        if (! $d['publico']) {
            $token = '';
        } elseif ($token === '' || $r->boolean('nuevo_enlace')) {
            $token = Str::random(24);
        }
        Ajuste::poner(Autocontestador::TOKEN, $token);

        return response()->json(['message' => 'Autocontestador guardado.'] + $this->estado());
    }

    /** Prende o apaga la respuesta automática en el WhatsApp vinculado por QR. Regresa el error, si hubo. */
    private function whatsapp(int $tallerId, bool $prender): ?string
    {
        if ($prender && ! $this->whatsappListo($tallerId)) {
            return 'Primero vincula el WhatsApp del taller con código QR (Configuración → WhatsApp: envío directo → Evolution API) y actívalo.';
        }
        try {
            // el aviso de Evolution se queda prendido aunque se apague el bot: con él llegan los chats
            if ($prender || $this->whatsappListo($tallerId)) {
                foreach (WhatsAppCloud::lineasQr($tallerId) as $linea) {
                    static::prenderAviso($linea);
                }
            }
        } catch (RuntimeException $e) {
            if ($prender) {
                return $e->getMessage();
            }
        }
        Ajuste::poner(Autocontestador::WHATSAPP, $prender ? '1' : '0');

        return null;
    }

    private function whatsappListo(int $tallerId): bool
    {
        return WhatsAppCloud::lineasQr($tallerId) !== [];
    }

    /**
     * Pide a Evolution que avise de cada mensaje (para los chats y el autocontestador) en esa línea del taller conectado.
     *
     * @throws RuntimeException si Evolution no responde
     */
    public static function prenderAviso(?int $linea): void
    {
        $token = Ajuste::valor(Autocontestador::WHATSAPP_TOKEN);
        if ($token === '') {
            $token = Str::random(32);
            Ajuste::poner(Autocontestador::WHATSAPP_TOKEN, $token);
        }
        WhatsAppCloud::evolutionWebhook(static::urlAviso($token), $linea);
    }

    /** Dirección a la que Evolution avisa de cada mensaje. */
    public static function urlAviso(string $token): string
    {
        $base = rtrim((string) config('services.evolution.webhook_url'), '/');

        return $base !== '' ? "{$base}/api/whatsapp/evolution/{$token}" : route('whatsapp.evolution', $token);
    }

    private function estado(): array
    {
        $token = Ajuste::valor(Autocontestador::TOKEN);
        $tallerId = (int) auth()->user()->taller_id;

        return [
            'precio' => Ajuste::valor(Autocontestador::PRECIO, '1') === '1',
            'publico' => $token !== '',
            'token' => $token,
            'whatsapp' => Ajuste::valor(Autocontestador::WHATSAPP, '0') === '1',
            'whatsapp_disponible' => $this->whatsappListo($tallerId),
        ];
    }

    private function taller(string $token): Taller
    {
        abort_if(strlen($token) < 20, 404);
        $tallerId = Ajuste::withoutGlobalScopes()->where('clave', Autocontestador::TOKEN)->where('valor', $token)->value('taller_id');
        abort_unless($tallerId, 404, 'Este enlace ya no está activo.');

        return Taller::findOrFail($tallerId);
    }

    /** Página pública: nombre y logo del taller. */
    public function publico(string $token)
    {
        $t = $this->taller($token);

        return response()->json(['taller' => $t->nombre, 'logo' => $t->logo ? route('taller.logo', $t->id) : null, 'whatsapp' => $t->whatsapp]);
    }

    public function preguntar(Request $r, string $token)
    {
        $t = $this->taller($token);
        $d = $r->validate(['q' => ['required', 'string', 'max:300']]);
        $res = Autocontestador::responder($t->id, $d['q']);

        // al público solo la respuesta, sin costos ni existencias por sucursal
        return response()->json(['texto' => $res['texto'], 'vago' => $res['vago']]);
    }
}
