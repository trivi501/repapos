<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // ajustes de cada taller leídos una vez por petición (ver Ajuste::todosDe)
        $this->app->scoped('ajustes.cache', fn () => new \ArrayObject);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Sesión web: si el token lleva más de N minutos sin usarse, ya no sirve (la app de Android no caduca).
        Sanctum::authenticateAccessTokensUsing(function ($token, bool $valido): bool {
            if (! $valido || $token->name === 'android') {
                return $valido;
            }
            // lo que eligió el taller en Configuración (si no eligió, SESION_INACTIVIDAD_MINUTOS)
            $minutos = \App\Http\Controllers\AuthController::minutosInactividad($token->tokenable?->taller_id);
            $ultimo = $token->last_used_at ?? $token->created_at;
            if ($minutos > 0 && $ultimo && $ultimo->lt(now()->subMinutes($minutos))) {
                $token->delete();

                return false;
            }

            return true;
        });
    }
}
