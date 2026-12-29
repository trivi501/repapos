<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/** Restablecer la contraseña de otra persona: una al azar, fácil de dictar, que se muestra una sola vez. */
class ContrasenaTemporal
{
    // sin letras ni números que se confunden (o/0, i/l/1)
    private const LETRAS = 'abcdefghjkmnpqrstuvwxyz23456789';

    /** @return array{message: string, nombre: string, acceso: string, password: string, texto: string} */
    public static function poner(User $u): array
    {
        $password = static::generar();
        $u->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        // cierra sus sesiones abiertas: la contraseña anterior ya no sirve en ningún equipo
        $u->tokens()->delete();

        return ['message' => "Contraseña de {$u->name} restablecida."]
            + static::datos($u, $password, 'esta es tu nueva contraseña de '.config('venta.producto'));
    }

    /** Lo que se muestra una sola vez, con el mensaje listo para WhatsApp. */
    public static function datos(User $u, string $password, string $aviso): array
    {
        return [
            'nombre' => $u->name, 'acceso' => $u->acceso(), 'password' => $password,
            'texto' => "Hola {$u->name}, {$aviso}:\n\n".($u->usuario ? 'Usuario' : 'Correo').": {$u->acceso()}\nContraseña: {$password}\n\n"
                .'Entra aquí: '.rtrim((string) config('app.frontend_url'), '/')."/login\nAl entrar, cámbiala en Mi perfil y contraseña.",
        ];
    }

    /** 12 caracteres en grupos de 4: "k7mp-4xqd-9rhw". */
    public static function generar(): string
    {
        $grupo = fn () => implode('', array_map(fn () => self::LETRAS[random_int(0, strlen(self::LETRAS) - 1)], range(1, 4)));

        return $grupo().'-'.$grupo().'-'.$grupo();
    }
}
