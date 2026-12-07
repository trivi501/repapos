<?php

namespace App\Http\Middleware;

use App\Support\Modulos;
use Closure;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;

/** El middleware de permisos de siempre, pero un módulo apagado por el taller tampoco se puede usar por la API. */
class PermisoConModulos extends PermissionMiddleware
{
    public function handle(Request $request, Closure $next, $permission, ?string $guard = null)
    {
        $user = $request->user();
        if ($user?->taller_id) {
            $permisos = is_array($permission) ? $permission : explode('|', (string) $permission);
            if (! Modulos::filtrarPermisos($user->taller_id, $permisos)) {
                abort(403, 'Este módulo está apagado. Actívalo en Configuración > Módulos.');
            }
        }

        return parent::handle($request, $next, $permission, $guard);
    }
}
