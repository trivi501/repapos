<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as ReglaPassword;
use Illuminate\Validation\ValidationException;

/** "¿Olvidaste tu contraseña?": manda un enlace por correo y con él se pone una contraseña nueva. */
class PasswordResetController extends Controller
{
    public const MENSAJE_ENVIADO = 'Si el correo está registrado, te llegará un enlace para restablecer tu contraseña. Revisa también la carpeta de spam.';

    public function enviarEnlace(Request $request)
    {
        $d = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $email = trim($d['email']);

        // Se manda después de responder: así la respuesta tarda lo mismo exista o no el correo,
        // y la misma respuesta siempre, para no revelar qué correos tienen cuenta.
        dispatch(function () use ($email) {
            try {
                Password::sendResetLink(['email' => $email]);
            } catch (\Throwable $e) {
                report($e);
            }
        })->afterResponse();

        return response()->json(['message' => self::MENSAJE_ENVIADO]);
    }

    public function restablecer(Request $request)
    {
        $d = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', ReglaPassword::min(8)],
        ]);

        $estado = Password::reset(
            ['email' => trim($d['email']), 'token' => $d['token'], 'password' => $d['password']],
            function (User $user, string $password) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                // cierra las sesiones abiertas en otros equipos
                $user->tokens()->delete();
                event(new PasswordReset($user));
            }
        );

        if ($estado !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'token' => ['El enlace no es válido o ya venció. Pide uno nuevo.'],
            ]);
        }

        return response()->json(['message' => 'Listo, tu contraseña se cambió. Ya puedes entrar con ella.']);
    }
}
