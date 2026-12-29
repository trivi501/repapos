<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'operacion' => \App\Http\Middleware\OperacionUnica::class,
            'role' => RoleMiddleware::class,
            'permission' => \App\Http\Middleware\PermisoConModulos::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'suscripcion' => \App\Http\Middleware\SuscripcionVigente::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // además del archivo de log, quedan en la pantalla "Errores" del dueño del sistema
        $exceptions->report(function (\Throwable $e): void {
            \App\Support\RegistroErrores::servidor($e);
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
