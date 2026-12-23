<?php

namespace App\Http\Middleware;

use App\Models\OperacionApp;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Operaciones con clave única (cabecera X-Operacion). La app manda la misma clave cada vez que reintenta:
 * la primera vez se hace y se guarda la respuesta; las demás solo reciben esa respuesta, sin cobrar,
 * vender ni mover inventario otra vez. La clave y los cambios se guardan juntos: o quedan los dos o ninguno.
 */
class OperacionUnica
{
    public const CABECERA = 'X-Operacion';

    public function handle(Request $request, Closure $next): Response
    {
        $clave = (string) $request->header(self::CABECERA);
        $usuario = $request->user();
        if ($clave === '' || ! $usuario || $request->isMethodSafe()) {
            return $next($request);
        }
        abort_unless(Str::isUuid($clave), 422, 'La clave de la operación no es válida.');
        $clave = strtolower($clave);
        $ruta = mb_substr($request->method().' '.$request->path(), 0, 190);

        if ($ya = $this->buscar($usuario->id, $clave)) {
            return $this->repetir($ya, $ruta);
        }

        if (DB::getDriverName() === 'mysql' && DB::transactionLevel() === 0) {
            // cada consulta ve lo último guardado: así el folio y la existencia no salen de una foto vieja
            DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }
        DB::beginTransaction();
        try {
            try {
                // si otro intento con la misma clave va a la mitad, aquí se espera a que termine
                $op = OperacionApp::create(['user_id' => $usuario->id, 'clave' => $clave, 'ruta' => $ruta]);
            } catch (UniqueConstraintViolationException) {
                DB::rollBack();
                $ya = $this->buscar($usuario->id, $clave);

                return $ya ? $this->repetir($ya, $ruta)
                    : response()->json(['message' => 'Esta operación se está guardando. Intenta de nuevo.'], 503);
            }
            $respuesta = $next($request);
            if (! $respuesta->isSuccessful()) {
                // no se hizo nada: la misma clave sirve para volver a intentarlo ya corregido
                DB::rollBack();

                return $respuesta;
            }
            $op->update(['codigo' => $respuesta->getStatusCode(), 'respuesta' => (string) $respuesta->getContent()]);
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        if (random_int(1, 200) === 1) {
            OperacionApp::where('created_at', '<', now()->subDays(180))->delete();
        }

        return $respuesta;
    }

    private function buscar(int $userId, string $clave): ?OperacionApp
    {
        return OperacionApp::where('user_id', $userId)->where('clave', $clave)->first();
    }

    private function repetir(OperacionApp $ya, string $ruta): Response
    {
        if ($ya->ruta !== $ruta) {
            return response()->json(['message' => 'Esa clave ya se usó en otra operación.'], 409);
        }

        return response((string) $ya->respuesta, $ya->codigo ?: 200,
            ['Content-Type' => 'application/json', 'X-Operacion-Repetida' => '1']);
    }
}
