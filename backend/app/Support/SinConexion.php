<?php

namespace App\Support;

use App\Models\AperturaCaja;
use App\Models\Bitacora;
use App\Models\Corte;
use App\Models\Sucursal;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Lo que la app de Android capturó sin internet y sube después. Las cabeceras dicen a qué hora se hizo
 * (X-Capturado), con qué folio provisional (X-Folio-Provisional) y cómo estaba el registro en la tablet (X-Base).
 * Los permisos, el taller y la sucursal se revisan igual que siempre.
 */
class SinConexion
{
    public const CAPTURADO = 'X-Capturado';

    public const FOLIO = 'X-Folio-Provisional';

    public const BASE = 'X-Base';

    /** Cuándo se capturó en la tablet, o null si la petición se hizo con internet. Nunca queda en el futuro. */
    public static function capturado(): ?CarbonInterface
    {
        $valor = (string) request()->header(self::CAPTURADO);
        // sin clave única no se acepta: es lo que evita cobrar dos veces
        if ($valor === '' || ! request()->header('X-Operacion') || ! auth()->check()) {
            return null;
        }
        try {
            $hora = Carbon::parse($valor)->setTimezone(config('app.timezone'));
        } catch (\Throwable) {
            return now();
        }

        return $hora->isFuture() ? now() : $hora;
    }

    public static function activa(): bool
    {
        return self::capturado() !== null;
    }

    public static function folio(): ?string
    {
        $f = (string) request()->header(self::FOLIO);

        return self::activa() && preg_match('/^SC-[A-Z0-9-]{1,16}$/', $f) ? $f : null;
    }

    /** Marca el registro nuevo con su folio provisional y su hora real (se llama al crear). */
    public static function marcar(\Illuminate\Database\Eloquent\Model $m): void
    {
        if ($hora = self::capturado()) {
            $m->folio_provisional = self::folio();
            $m->sin_conexion_at = $hora;
        }
    }

    /** Valor que tenía el registro en la tablet cuando se hizo el cambio (null = no se mandó: no se compara). */
    public static function base(string $campo): mixed
    {
        if (! self::activa()) {
            return null;
        }
        $base = json_decode(rawurldecode((string) request()->header(self::BASE)), true);

        return is_array($base) ? ($base[$campo] ?? null) : null;
    }

    /**
     * Compara lo que veía la tablet con lo que hay ahora. false = se puede hacer el cambio;
     * true = alguien ya lo dejó así, no hay nada que hacer. Si alguien puso otra cosa, se rechaza con 409.
     */
    public static function yaEstaba(string $campo, mixed $actual, mixed $nuevo, string $que, callable $texto): bool
    {
        $base = self::base($campo);
        if ($base === null) {
            return false;
        }
        if ($actual === $nuevo) {
            return true;
        }
        if ($actual !== $base) {
            throw new HttpResponseException(response()->json(['choque' => true, 'actual' => $actual,
                'message' => "{$que}: mientras no había internet alguien lo cambió a «{$texto($actual)}». Se quedó así; "
                    ."tú habías puesto «{$texto($nuevo)}».",
            ], 409));
        }

        return false;
    }

    /**
     * En qué momento entra a la caja un cobro hecho sin conexión:
     * - a su hora real, si ese turno todavía no tiene corte;
     * - ahorita, si ya se hizo el corte y hay una caja abierta hoy (el corte hecho no se toca);
     * - si no hay caja abierta, responde 423 y la app lo guarda hasta que la abran.
     */
    public static function fechaDeCobro(): CarbonInterface
    {
        $hora = self::capturado();
        if (! $hora) {
            return now();
        }
        $caja = AperturaCaja::actual();
        $ultimo = Corte::orderByDesc('fecha')->orderByDesc('turno')->first();
        $sinCorte = ! $ultimo || $hora->gte($ultimo->fin());
        if ($caja && $sinCorte && $hora->gte($caja->abierta_at) && $hora->isSameDay($caja->fecha)) {
            return $hora;
        }
        if ($caja && $caja->fecha->isToday()) {
            return now();
        }
        // talleres que nunca abren caja en esta sucursal: sus abonos no la necesitan
        if (! $caja && ! AperturaCaja::exists()) {
            return $sinCorte ? $hora : now();
        }

        throw new HttpResponseException(response()->json(['esperar' => 'caja',
            'message' => $caja ? 'Espera a que se cierre la caja del '.$caja->fecha->format('d/m/Y').' y se abra la de hoy.'
                : 'Espera a que se abra la caja para entrar.',
        ], 423));
    }

    /** Vender sin conexión: hace falta una caja, menos en un almacén, donde nunca se vende. */
    public static function revisarVenta(): void
    {
        if (Sucursal::actual()?->es_almacen) {
            throw new \RuntimeException((string) AperturaCaja::motivoSinVenta());
        }
        if (! AperturaCaja::actual()) {
            throw new HttpResponseException(response()->json(['esperar' => 'caja',
                'message' => 'Espera a que se abra la caja para entrar.'], 423));
        }
        self::fechaDeCobro();
    }

    /** Avisos para quien sube el cambio ("se cobró de más"…); también quedan en la bitácora para el dueño. */
    public static function avisar(string $texto, array $datos = []): void
    {
        $avisos = request()->attributes->get('avisos_sin_conexion', []);
        $avisos[] = $texto;
        request()->attributes->set('avisos_sin_conexion', $avisos);
        Bitacora::registrar('sin_conexion', $texto, $datos);
    }

    /** Se agrega a la respuesta solo si hubo algo que avisar. */
    public static function avisos(): array
    {
        $avisos = request()->attributes->get('avisos_sin_conexion', []);

        return $avisos ? ['avisos' => $avisos] : [];
    }
}
