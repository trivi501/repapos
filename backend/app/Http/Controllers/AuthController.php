<?php

namespace App\Http\Controllers;

use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            // se llama "email" por la app de Android ya instalada, pero también puede ser el usuario
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $user = \App\Support\Acceso::buscar($credentials['email']);

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            if ($user) {
                \App\Models\Bitacora::registrar('sesion', "Intento de entrada de {$user->name} con contraseña incorrecta.", [], $user);
            }
            throw ValidationException::withMessages([
                'email' => ['Las credenciales proporcionadas son incorrectas.'],
            ]);
        }

        $token = $user->createToken(self::nombreToken($request))->plainTextToken;
        \App\Models\Bitacora::registrar('sesion', "{$user->name} entró al sistema (".self::nombreToken($request).').', [], $user);

        return response()->json([
            'token' => $token,
            'user' => self::formatUser($user),
        ]);
    }

    /** La app de Android se queda con su sesión; la web se cierra tras SESION_INACTIVIDAD_MINUTOS sin usarse. */
    public static function nombreToken(Request $request): string
    {
        return str_starts_with((string) $request->userAgent(), 'RepaPOSAndroid/') ? 'android' : 'web';
    }

    /** Opciones de minutos sin actividad para cerrar la sesión web (0 = nunca). */
    public const MINUTOS_INACTIVIDAD = [0, 15, 30, 60, 120, 240, 480];

    /** Minutos sin actividad para cerrar la sesión web: lo que eligió el taller, o SESION_INACTIVIDAD_MINUTOS. */
    public static function minutosInactividad(?int $tallerId): int
    {
        $porDefecto = (int) config('sanctum.inactividad', 30);

        return $tallerId ? (int) \App\Models\Ajuste::valorDe($tallerId, 'sesion_inactividad', (string) $porDefecto) : $porDefecto;
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sesión cerrada correctamente.']);
    }

    public function me(Request $request)
    {
        return response()->json(self::formatUser($request->user()));
    }

    public static function formatUser(User $user): array
    {
        $taller = $user->taller;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'usuario' => $user->usuario,
            'email' => $user->email,
            'roles' => $user->getRoleNames(),
            // sin los permisos de los módulos que el taller no usa
            'permissions' => $user->taller_id
                ? \App\Support\Modulos::filtrarPermisos($user->taller_id, $user->getAllPermissions()->pluck('name'))
                : $user->getAllPermissions()->pluck('name'),
            'modulos' => $user->taller_id ? \App\Support\Modulos::encendidos($user->taller_id) : [],
            'es_superadmin' => $user->esSuperadmin(),
            'inactividad_minutos' => self::minutosInactividad($user->taller_id),
            'sucursal_id' => $user->sucursal_id,
            'pantalla_inicial' => $user->pantalla_inicial,
            'sucursales' => $user->taller_id
                ? Sucursal::withoutGlobalScopes()->where('taller_id', $user->taller_id)->orderBy('es_almacen')->orderBy('id')->get(['id', 'nombre', 'es_almacen'])
                    // el WhatsApp que le toca (el suyo o el general) envía directo
                    ->each(fn ($s) => $s->setAttribute('whatsapp_api', \App\Support\WhatsAppCloud::activaPara($user->taller_id, \App\Support\WhatsAppCloud::lineaDe($user->taller_id, $s->id))))
                : [],
            'taller' => $taller ? [
                'id' => $taller->id,
                'nombre' => $taller->nombre,
                'logo_url' => $taller->logoUrl(),
                'vigente' => $taller->vigente(),
                'estado_texto' => $taller->estadoTexto(),
                // con la API de WhatsApp activa, los botones de WhatsApp envían directo
                'whatsapp_api' => \App\Support\WhatsAppCloud::activaPara($taller->id),
            ] : null,
        ];
    }
}
