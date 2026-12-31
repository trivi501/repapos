<?php

namespace App\Http\Controllers;

use App\Models\Taller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

/** Un taller nuevo se da de alta solo y empieza su prueba gratis. */
class RegistroController extends Controller
{
    public function store(Request $r)
    {
        $user = static::crear($r->validate(static::reglas($r) + [
            // aquí el correo es obligatorio: sin él, el dueño no podría recuperar su contraseña
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], self::MENSAJES));

        return response()->json([
            'token' => $user->createToken(AuthController::nombreToken($r))->plainTextToken,
            'user' => AuthController::formatUser($user),
            'message' => '¡Bienvenido! Tu prueba gratis de '.config('venta.dias_prueba').' días ya empezó.',
        ], 201);
    }

    public const MENSAJES = [
        'taller.required' => 'Escribe el nombre del taller.',
        'whatsapp.regex' => 'El WhatsApp debe tener entre 10 y 15 dígitos.',
    ];

    /** Lo que se pide de un taller nuevo, por su dueño o desde el panel del dueño del sistema. Deja el WhatsApp en puros dígitos. */
    public static function reglas(Request $r): array
    {
        // un número pegado desde los contactos del celular trae puntos o caracteres invisibles: solo cuentan los dígitos
        if ($r->filled('whatsapp') && is_string($r->input('whatsapp'))) {
            $r->merge(['whatsapp' => preg_replace('/\D/', '', $r->input('whatsapp')) ?: '0']);
        }

        return [
            'taller' => ['required', 'string', 'max:120'],
            'whatsapp' => ['nullable', 'string', 'regex:/^\d{10,15}$/'],
            'name' => ['required', 'string', 'max:120'],
            // código del taller que lo recomendó (enlace /registro?ref=CODIGO); uno que no existe se ignora
            'ref' => ['nullable', 'string', 'max:20'],
        ];
    }

    /** Crea el taller en prueba y a su administrador. */
    public static function crear(array $d): User
    {
        return DB::transaction(function () use ($d) {
            $taller = Taller::create([
                'nombre' => trim($d['taller']),
                'whatsapp' => $d['whatsapp'] ?? null,
                'estado' => Taller::PRUEBA,
                'prueba_hasta' => today()->addDays(config('venta.dias_prueba')),
                'referido_por_id' => $d['referido_por_id'] ?? (empty($d['ref']) ? null : Taller::where('codigo_referido', strtoupper(trim($d['ref'])))->value('id')),
            ]);
            $user = User::create([
                'taller_id' => $taller->id, 'name' => trim($d['name']), 'usuario' => $d['usuario'] ?? null, 'email' => $d['email'] ?? null, 'password' => $d['password'],
            ]);
            $user->assignRole(User::ROL_ADMIN);

            return $user;
        });
    }

    /** Datos públicos del producto para la página de venta. */
    public function producto()
    {
        return response()->json(collect(config('venta'))->only(['producto', 'dias_prueba', 'precio_mensual', 'precio_anual', 'precio_mensual_usd', 'precio_anual_usd', 'moneda', 'whatsapp']));
    }
}
