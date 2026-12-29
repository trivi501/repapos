<?php

namespace App\Support;

use App\Models\ErrorSistema;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Guarda los errores de la página web y del servidor. Los repetidos se juntan en una fila por su huella.
 * Nunca lanza nada: un error al guardar un error no debe estorbarle a nadie. Se quitan correos, números largos y claves.
 */
class RegistroErrores
{
    /** Tope de errores distintos: el aviso de la web es público y no debe poder llenar la base. */
    private const MAXIMO = 2000;

    public static function servidor(Throwable $e): void
    {
        try {
            $r = app()->runningInConsole() && ! request()->route() ? null : request();
            [$archivo, $linea] = static::lugar($e);
            $datos = [
                'origen' => ErrorSistema::SERVIDOR,
                'tipo' => class_basename($e),
                'mensaje' => $e instanceof QueryException
                    // el texto original trae los datos de la consulta: se quita todo lo que va entre comillas
                    ? preg_replace("/'[^']*'/", "'…'", (string) $e->getPrevious()?->getMessage()).' · '.$e->getSql()
                    : $e->getMessage(),
                'pantalla' => $r ? $r->method().' '.($r->route()?->uri() ?? 'sin ruta') : 'tarea programada o comando',
                'detalle' => static::traza($e),
                'navegador' => static::navegador((string) $r?->userAgent()),
            ];
            $huella = get_class($e)."|{$archivo}|{$linea}";
            $user = $r?->user();
        } catch (Throwable) {
            return;
        }
        $guardar = fn () => static::guardar($datos, $huella, $user);
        // dentro de una transacción que se va a deshacer se perdería: se guarda al terminar la petición
        DB::transactionLevel() > 0 ? app()->terminating($guardar) : $guardar();
    }

    /** @param array{tipo: string, mensaje: string, pantalla: string, detalle?: ?string} $d */
    public static function web(array $d, ?User $user, string $agente): void
    {
        static::guardar([
            'origen' => ErrorSistema::WEB, 'navegador' => static::navegador($agente),
            // los ids y enlaces con código cambian: así el mismo error se junta
            'pantalla' => preg_replace(['/[?#].*$/', '#/\d+(?=/|$)#', '#/[\w-]{20,}(?=/|$)#'], ['', '/{id}', '/{código}'], $d['pantalla']),
        ] + $d, null, $user);
    }

    private static function guardar(array $d, ?string $huella, ?User $user): void
    {
        try {
            $d['tipo'] = Str::limit($d['tipo'], 117);
            $d['mensaje'] = Str::limit(static::limpiar($d['mensaje']), 490);
            $d['pantalla'] = Str::limit($d['pantalla'], 190);
            $d['detalle'] = Str::limit(static::limpiar((string) ($d['detalle'] ?? '')), 6000);
            // los nombres de archivo compilados y los números cambian en cada versión
            $huella = hash('sha256', $d['origen'].'|'.($huella ?? $d['tipo'].'|'.$d['pantalla'].'|'
                .preg_replace(['/(chunk|main)-[\w-]+\.js/', '/\d+/'], ['$1.js', '#'], $d['mensaje'])));

            DB::transaction(function () use ($d, $huella, $user) {
                $e = ErrorSistema::where('huella', $huella)->lockForUpdate()->first();
                if (! $e && ErrorSistema::count() >= self::MAXIMO) {
                    return;
                }
                $e ??= new ErrorSistema(['huella' => $huella, 'primera_vez' => now(), 'talleres' => []]);
                $talleres = $e->talleres ?? [];
                if ($user?->taller_id && ! in_array($user->taller_id, $talleres, true)) {
                    $talleres[] = $user->taller_id;
                }
                // si ya estaba resuelto y vuelve a salir, regresa a pendientes
                $e->fill($d + ['veces' => $e->veces + 1, 'talleres' => $talleres, 'taller_id' => $user?->taller_id, 'user_id' => $user?->id,
                    'ultima_vez' => now(), 'resuelto_at' => null])->save();
            }, 2);
        } catch (Throwable) {
            // sin base de datos: queda en storage/logs, como siempre
        }
    }

    /** Dónde fue: la primera línea del código propio, no la de una librería. */
    private static function lugar(Throwable $e): array
    {
        foreach ([['file' => $e->getFile(), 'line' => $e->getLine()], ...$e->getTrace()] as $t) {
            if (isset($t['file']) && str_starts_with($t['file'], app_path())) {
                return [static::corto($t['file']), $t['line'] ?? 0];
            }
        }

        return [static::corto($e->getFile()), $e->getLine()];
    }

    /** Los pasos hasta el error, sin los valores que llevaba cada función. */
    private static function traza(Throwable $e): string
    {
        $lineas = [static::corto($e->getFile()).':'.$e->getLine()];
        foreach (array_slice($e->getTrace(), 0, 40) as $t) {
            $lineas[] = (isset($t['file']) ? static::corto($t['file']).':'.($t['line'] ?? 0).'  ' : '').($t['class'] ?? '').($t['type'] ?? '').$t['function'].'()';
        }

        return implode("\n", $lineas);
    }

    private static function corto(string $archivo): string
    {
        return ltrim(str_replace([base_path(), '\\'], ['', '/'], $archivo), '/');
    }

    private static function limpiar(string $t): string
    {
        return (string) preg_replace([
            '/[\w.+-]+@[\w-]+(\.[\w-]+)+/u',
            '/\b(bearer|password|contraseña|token|secret|api[_-]?key)\b(["\']?\s*[=:]\s*|\s+(?=[\w|-]{20}))["\']?[^\s"\',&]+/iu',
            '/(?<![\w.:])\+?\d[\d -]{6,}\d(?![\w])/',
        ], ['[correo]', '$1 [oculto]', '[número]'], mb_scrub($t));
    }

    private static function navegador(string $ua): string
    {
        if ($ua === '') {
            return '';
        }
        $n = match (true) {
            str_contains($ua, 'Edg') => 'Edge',
            str_contains($ua, 'OPR/') => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            (bool) preg_match('/Firefox|FxiOS/', $ua) => 'Firefox',
            (bool) preg_match('/Chrome|CriOS/', $ua) => 'Chrome',
            str_contains($ua, 'Safari') => 'Safari',
            default => Str::limit($ua, 25),
        };
        $s = match (true) {
            str_contains($ua, 'Android') => 'Android',
            (bool) preg_match('/iPhone|iPad/', $ua) => 'iPhone/iPad',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'Mac',
            str_contains($ua, 'Linux') => 'Linux',
            default => '',
        };

        return $s === '' ? $n : "{$n} en {$s}";
    }
}
