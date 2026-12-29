<?php

namespace App\Http\Controllers;

use App\Models\Sucursal;
use App\Models\WhatsappMensaje;
use App\Support\WhatsApp;
use App\Support\WhatsAppCloud;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Envío directo de WhatsApp de cada taller: Evolution API (QR) o la API oficial de Meta. */
class WhatsAppApiController extends Controller
{
    /** Qué número se está configurando: el general (sin "sucursal") o el de una sucursal del taller. */
    private function linea(Request $r): ?int
    {
        $r->validate(['sucursal' => ['nullable', 'integer']]);
        if (! $r->filled('sucursal')) {
            return null;
        }
        $s = Sucursal::findOrFail($r->integer('sucursal'));
        abort_if($r->user()->sucursal_id && $r->user()->sucursal_id !== $s->id, 403, 'Solo puedes configurar el WhatsApp de tu sucursal.');

        return $s->id;
    }

    private function valor(string $clave, ?int $linea, string $porDefecto = ''): string
    {
        return WhatsAppCloud::valor($clave, $linea, $porDefecto);
    }

    /** Sucursales que este usuario puede configurar, y si ya tienen número propio. */
    private function sucursales(Request $r): array
    {
        $u = $r->user();

        return Sucursal::when($u->sucursal_id, fn ($q) => $q->where('id', $u->sucursal_id))->orderBy('id')->get(['id', 'nombre'])
            ->map(fn ($s) => ['id' => $s->id, 'nombre' => $s->nombre, 'propio' => WhatsAppCloud::lineaDe($u->taller_id, $s->id) !== null])->all();
    }

    /** La configuración, sin el token: solo se dice si hay uno y sus últimos 4 caracteres. */
    public function show(Request $r)
    {
        $linea = $this->linea($r);
        $token = WhatsAppCloud::token($this->valor(WhatsAppCloud::TOKEN, $linea));

        return response()->json([
            'sucursal' => $linea,
            'propio' => $linea === null || WhatsAppCloud::lineaDe($r->user()->taller_id, $linea) !== null,
            'sucursales' => $this->sucursales($r),
            'proveedor' => WhatsAppCloud::proveedor($linea),
            'activa' => WhatsAppCloud::config($linea) !== null,
            'encendida' => $this->valor(WhatsAppCloud::ACTIVA, $linea) === '1',
            'dueno' => $this->valor(WhatsAppCloud::DUENO, $linea),
            'evolution' => [
                'disponible' => WhatsAppCloud::evolutionDisponible(),
                'instancia' => WhatsAppCloud::evolutionDisponible() ? WhatsAppCloud::instancia($linea) : null,
            ],
            'tiene_token' => $token !== null,
            'token_final' => $token ? mb_substr($token, -4) : null,
            // el token guardado ya no se puede leer (cambió APP_KEY)
            'token_ilegible' => $this->valor(WhatsAppCloud::TOKEN, $linea) !== '' && $token === null,
            'numero_id' => $this->valor(WhatsAppCloud::NUMERO_ID, $linea),
            'plantilla' => $this->valor(WhatsAppCloud::PLANTILLA, $linea),
            'idioma' => $this->valor(WhatsAppCloud::IDIOMA, $linea, 'es_MX'),
        ]);
    }

    public function update(Request $r)
    {
        $linea = $this->linea($r);
        if ($linea && ! $r->boolean('propio')) {
            // lo que ya tenía capturado se conserva, por si lo vuelve a usar
            WhatsAppCloud::poner(WhatsAppCloud::PROPIO, $linea, '0');

            return response()->json(['message' => 'Listo: esta sucursal manda sus mensajes con el WhatsApp general del taller.']);
        }
        $d = $r->validate([
            'proveedor' => ['nullable', Rule::in([WhatsAppCloud::EVOLUTION, WhatsAppCloud::META])],
            'numero_id' => ['nullable', 'regex:/^\d{5,30}$/'],
            'token' => ['nullable', 'string', 'min:20', 'max:2000'],
            'quitar_token' => ['nullable', 'boolean'],
            'plantilla' => ['nullable', 'regex:/^[a-z0-9_]{1,512}$/'],
            'idioma' => ['nullable', 'regex:/^[a-z]{2,3}(_[A-Z]{2})?$/'],
            'dueno' => ['nullable', 'regex:/^[\d\s\-\+\(\)]{10,20}$/'],
            'encendida' => ['nullable', 'boolean'],
        ], [
            'numero_id.regex' => 'El ID del número son solo dígitos (lo ves en Meta, en WhatsApp → Configuración de la API).',
            'token.min' => 'Ese token es muy corto: copia el token completo.',
            'plantilla.regex' => 'El nombre de la plantilla va en minúsculas, sin espacios ni acentos (ej. aviso_taller).',
            'idioma.regex' => 'El idioma va como es_MX o es.',
            'dueno.regex' => 'El número del dueño debe tener al menos 10 dígitos.',
        ]);

        $proveedor = $d['proveedor'] ?? WhatsAppCloud::proveedor($linea);
        if ($linea) {
            WhatsAppCloud::poner(WhatsAppCloud::PROPIO, $linea, '1');
        }
        WhatsAppCloud::poner(WhatsAppCloud::PROVEEDOR, $linea, $proveedor);
        WhatsAppCloud::poner(WhatsAppCloud::DUENO, $linea, preg_replace('/\D/', '', (string) ($d['dueno'] ?? '')));

        $token = trim((string) ($d['token'] ?? ''));
        if ($r->boolean('quitar_token')) {
            WhatsAppCloud::poner(WhatsAppCloud::TOKEN, $linea, '');
        } elseif ($token !== '') {
            WhatsAppCloud::poner(WhatsAppCloud::TOKEN, $linea, WhatsAppCloud::cifrar($token));
        }
        WhatsAppCloud::poner(WhatsAppCloud::NUMERO_ID, $linea, (string) ($d['numero_id'] ?? ''));
        WhatsAppCloud::poner(WhatsAppCloud::PLANTILLA, $linea, (string) ($d['plantilla'] ?? ''));
        WhatsAppCloud::poner(WhatsAppCloud::IDIOMA, $linea, (string) ($d['idioma'] ?? '') ?: 'es_MX');

        if (! $r->boolean('encendida')) {
            WhatsAppCloud::poner(WhatsAppCloud::ACTIVA, $linea, '0');

            return response()->json(['message' => 'Configuración de WhatsApp guardada (apagada: los botones abren WhatsApp como antes).']);
        }

        // solo se enciende si de verdad puede enviar
        try {
            $conectado = $proveedor === WhatsAppCloud::EVOLUTION ? $this->verificarEvolution($linea) : $this->verificarMeta($d['numero_id'] ?? '', $linea);
        } catch (RuntimeException $e) {
            WhatsAppCloud::poner(WhatsAppCloud::ACTIVA, $linea, '0');

            return response()->json(['message' => 'Se guardó, pero no se activó: '.$e->getMessage()], 422);
        }
        WhatsAppCloud::poner(WhatsAppCloud::ACTIVA, $linea, '1');
        // con el WhatsApp por QR, los mensajes que llegan se ven en Ajustes → WhatsApp → Chats
        if ($proveedor === WhatsAppCloud::EVOLUTION) {
            try {
                AutocontestadorController::prenderAviso($linea);
            } catch (RuntimeException) {
                // se puede volver a intentar desde Chats; enviar sí funciona
            }
        }

        return response()->json(['message' => "WhatsApp conectado{$conectado}. Los botones de WhatsApp ".($linea ? 'de esta sucursal ' : '').'ahora envían directo.']);
    }

    private function verificarEvolution(?int $linea): string
    {
        if (! WhatsAppCloud::evolutionDisponible()) {
            throw new RuntimeException('el servidor no tiene Evolution API instalada (falta EVOLUTION_URL y EVOLUTION_API_KEY en el .env).');
        }
        if (WhatsAppCloud::evolutionEstado($linea) !== 'open') {
            throw new RuntimeException('primero vincula el WhatsApp escaneando el código QR.');
        }

        return ' por código QR';
    }

    private function verificarMeta(string $numeroId, ?int $linea): string
    {
        $guardado = WhatsAppCloud::token($this->valor(WhatsAppCloud::TOKEN, $linea));
        if (! $guardado || $numeroId === '') {
            throw new RuntimeException('para activarla hacen falta el token y el ID del número.');
        }
        $info = WhatsAppCloud::probar($guardado, $numeroId);

        return ": {$info['nombre']} ({$info['numero']})";
    }

    /** Comprueba con Meta el token y el número que están guardados. */
    public function probar(Request $r)
    {
        $linea = $this->linea($r);
        $token = WhatsAppCloud::token($this->valor(WhatsAppCloud::TOKEN, $linea));
        $numeroId = $this->valor(WhatsAppCloud::NUMERO_ID, $linea);
        if (! $token || $numeroId === '') {
            return response()->json(['message' => 'Primero guarda el token y el ID del número.'], 422);
        }
        try {
            $info = WhatsAppCloud::probar($token, $numeroId);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => "Conexión correcta: {$info['nombre']} ({$info['numero']}).", 'info' => $info]);
    }

    // ------------------------------------------------------------------ Evolution API (QR)

    public function evolutionEstado(Request $r)
    {
        $linea = $this->linea($r);

        return $this->conEvolution(fn () => ['estado' => WhatsAppCloud::evolutionEstado($linea)]);
    }

    /** Regresa el QR para vincular el WhatsApp (se escanea desde WhatsApp → Dispositivos vinculados). */
    public function evolutionConectar(Request $r)
    {
        $linea = $this->linea($r);

        return $this->conEvolution(fn () => WhatsAppCloud::evolutionQr($linea));
    }

    public function evolutionDesconectar(Request $r)
    {
        $linea = $this->linea($r);

        return $this->conEvolution(function () use ($linea) {
            WhatsAppCloud::evolutionDesconectar($linea);
            if (WhatsAppCloud::proveedor($linea) === WhatsAppCloud::EVOLUTION) {
                WhatsAppCloud::poner(WhatsAppCloud::ACTIVA, $linea, '0');   // sin número vinculado ya no puede enviar
            }

            return ['message' => 'WhatsApp desvinculado. Los botones vuelven a abrir WhatsApp.'];
        });
    }

    private function conEvolution(callable $accion)
    {
        if (! WhatsAppCloud::evolutionDisponible()) {
            return response()->json(['message' => 'El servidor no tiene Evolution API instalada. Sigue la guía deploy/EVOLUTION-API.md.'], 422);
        }
        try {
            return response()->json($accion());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    // ------------------------------------------------------------------ mensajes enviados

    /** Historial de mensajes del taller, con filtros. */
    public function mensajes(Request $r)
    {
        $linea = WhatsAppCloud::linea();
        $q = WhatsappMensaje::with('user:id,name')->deLinea($linea)
            ->when(in_array($r->input('estado'), [WhatsappMensaje::ENVIADO, WhatsappMensaje::FALLIDO], true), fn ($w) => $w->where('estado', $r->input('estado')))
            ->when($r->filled('desde'), fn ($w) => $w->where('created_at', '>=', $r->date('desde')->startOfDay()))
            ->when($r->filled('hasta'), fn ($w) => $w->where('created_at', '<', $r->date('hasta')->startOfDay()->addDay()))
            ->when($r->filled('q'), function ($w) use ($r) {
                $texto = '%'.$r->input('q').'%';
                $w->where(fn ($x) => $x->where('telefono', 'like', $texto)->orWhere('texto', 'like', $texto));
            });

        $conteo = (clone $q)->toBase()->reorder()
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN estado = ? THEN 1 ELSE 0 END) as enviados', [WhatsappMensaje::ENVIADO])->first();

        return response()->json($q->latest('id')->paginate(50)->toArray() + [
            'conteo' => ['total' => (int) $conteo->total, 'enviados' => (int) $conteo->enviados, 'fallidos' => (int) $conteo->total - (int) $conteo->enviados],
            'activa' => WhatsAppCloud::config($linea) !== null,
        ]);
    }

    /** Vuelve a mandar un mensaje (normalmente uno que falló), desde el mismo número. */
    public function reenviar(WhatsappMensaje $mensaje)
    {
        $linea = WhatsAppCloud::lineaDe($mensaje->taller_id, $mensaje->sucursal_id);
        if (! WhatsAppCloud::config($linea)) {
            return response()->json(['message' => 'El envío directo de WhatsApp no está activo en este taller.'], 422);
        }
        $nuevo = WhatsAppCloud::enviar($mensaje->telefono, $mensaje->texto, $linea);
        if ($nuevo->estado !== WhatsappMensaje::ENVIADO) {
            return response()->json(['message' => "No se envió a {$mensaje->telefono}: {$nuevo->error}"], 422);
        }

        return response()->json(['message' => "Mensaje reenviado a {$mensaje->telefono}."]);
    }

    // ------------------------------------------------------------------ envío

    /** Lo que antes abría WhatsApp, ahora se manda directo. Sin número va al dueño (el corte de caja). */
    public function enviar(Request $r)
    {
        $d = $r->validate([
            'numero' => ['nullable', 'string', 'max:30'],
            'texto' => ['required', 'string', 'max:4096'],
        ]);
        // sale del número de la sucursal en la que se trabaja (o del general, si no tiene propio)
        $linea = WhatsAppCloud::linea();
        $config = WhatsAppCloud::config($linea);
        if (! $config) {
            return response()->json(['message' => 'El envío directo de WhatsApp no está activo en este taller.'], 422);
        }
        $numero = WhatsApp::numero($d['numero'] ?? null) ?? WhatsApp::numero($config['dueno']);
        if (! $numero) {
            return response()->json(['message' => 'Este mensaje no tiene a quién mandarse. Captura el WhatsApp del dueño en Configuración → WhatsApp.'], 422);
        }

        $mensaje = WhatsAppCloud::enviar($numero, $d['texto'], $linea);
        if ($mensaje->estado !== WhatsappMensaje::ENVIADO) {
            return response()->json(['message' => "No se envió a {$numero}: {$mensaje->error}"], 422);
        }

        return response()->json(['message' => "Mensaje enviado por WhatsApp a {$numero}."]);
    }
}
