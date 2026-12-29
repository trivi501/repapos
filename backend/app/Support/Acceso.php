<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Con qué entra cada persona: un nombre de usuario (único en todo RepaPOS, sin @) o su correo. */
class Acceso
{
    public static function normalizar(string $texto): string
    {
        return Str::lower(Str::ascii(trim($texto)));
    }

    /** A quién le toca lo que se escribió en "Usuario o correo". */
    public static function buscar(string $texto): ?User
    {
        return str_contains($texto, '@')
            ? User::where('email', trim($texto))->first()
            : User::where('usuario', static::normalizar($texto))->first();
    }

    /** Valida usuario y correo: hace falta al menos uno. */
    public static function validar(Request $r, array $mas = [], ?User $u = null, array $mensajes = []): array
    {
        if (is_string($r->input('usuario'))) {
            $r->merge(['usuario' => static::normalizar($r->input('usuario')) ?: null]);
        } elseif ($u && ! $r->has('usuario')) {
            // la app de Android todavía no lo manda: se conserva el que tenía
            $r->merge(['usuario' => $u->usuario]);
        }

        $d = $r->validate([
            'usuario' => ['nullable', 'string', 'regex:/^[a-z0-9][a-z0-9._-]{2,39}$/', Rule::unique('users', 'usuario')->ignore($u?->id)],
            'email' => ['nullable', 'required_without:usuario', 'email', 'max:255', Rule::unique('users', 'email')->ignore($u?->id)],
        ] + $mas, $mensajes + [
            'usuario.regex' => 'El usuario lleva de 3 a 40 letras o números, sin espacios. Puede llevar punto, guion o guion bajo.',
            'usuario.unique' => 'Ese usuario ya está ocupado. Prueba agregándole el nombre del taller, por ejemplo juan.centro.',
            'email.required_without' => 'Escribe un usuario o un correo para entrar.',
            'password_actual.current_password' => 'La contraseña actual no es correcta.',
        ]);

        return ['usuario' => $d['usuario'] ?? null, 'email' => $d['email'] ?? null] + $d;
    }
}
