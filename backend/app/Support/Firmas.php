<?php

namespace App\Support;

use App\Models\Ajuste;
use App\Models\OrdenReparacion;
use App\Models\RecepcionConsola;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Firma de enterado: el cliente abre el enlace que le llega por WhatsApp (o firma en el mostrador),
 * ve su nota y firma con el dedo. La imagen se guarda en privado y sale en el PDF.
 */
class Firmas
{
    public const TIPOS = ['orden' => OrdenReparacion::class, 'consola' => RecepcionConsola::class];

    public static function buscar(string $tipo, string $token): ?Model
    {
        $clase = self::TIPOS[$tipo] ?? null;

        return $clase && strlen($token) >= 20 ? $clase::withoutGlobalScopes()->where('token', $token)->first() : null;
    }

    /** Página (Angular) donde se firma. */
    public static function enlace(string $tipo, Model $m): string
    {
        return rtrim(config('app.frontend_url'), '/')."/firmar/{$tipo}/{$m->token}";
    }

    /** Guarda la firma (PNG en data URI, como la manda el navegador). */
    public static function guardar(Model $m, string $tipo, string $dataUri, string $nombre): void
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUri, $x)) {
            throw new InvalidArgumentException('La firma no llegó bien. Vuelve a intentarlo.');
        }
        $png = base64_decode($x[1], true);
        $info = $png !== false ? @getimagesizefromstring($png) : false;
        if (! $info || $info[2] !== IMAGETYPE_PNG || strlen($png) > 600_000 || $info[0] > 3000 || $info[1] > 3000) {
            throw new InvalidArgumentException('La firma no llegó bien. Vuelve a intentarlo.');
        }
        $ruta = "firmas/{$m->taller_id}/{$tipo}-{$m->id}-".Str::random(8).'.png';
        Storage::disk('local')->put($ruta, $png);
        if ($m->firma_ruta) {
            Storage::disk('local')->delete($m->firma_ruta);
        }
        $m->forceFill(['firma_ruta' => $ruta, 'firma_nombre' => trim($nombre), 'firmado_at' => now()])->save();
    }

    public static function quitar(Model $m): void
    {
        if ($m->firma_ruta) {
            Storage::disk('local')->delete($m->firma_ruta);
        }
        $m->forceFill(['firma_ruta' => null, 'firma_nombre' => null, 'firmado_at' => null])->save();
    }

    /** La firma como data URI, para el PDF y para enseñarla en la página. */
    public static function imagen(Model $m): ?string
    {
        if (! $m->firma_ruta || ! Storage::disk('local')->exists($m->firma_ruta)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode(Storage::disk('local')->get($m->firma_ruta));
    }

    /** Lo que el cliente ve antes de firmar: los datos de su nota y lo que está aceptando. */
    public static function resumen(string $tipo, Model $m): array
    {
        $m->loadMissing('taller');
        if ($m instanceof OrdenReparacion) {
            $m->loadMissing(['cliente' => fn ($q) => $q->withoutGlobalScopes(), 'equipo' => fn ($q) => $q->withoutGlobalScopes()]);
            $grupo = $m->delGrupo();
            $datos = [
                'titulo' => 'Orden de servicio',
                'folio' => (string) $m->folio,
                'cliente' => $m->cliente?->nombre_completo,
                'filas' => array_values(array_filter([
                    ['Fecha', $m->created_at->format('d/m/Y H:i')],
                    ['Equipo', trim(($m->equipo?->nombre ?? '').' '.($m->equipo?->color ?? ''))],
                    ['Falla', $m->falla_reportada],
                    $m->observaciones ? ['Observaciones', $m->observaciones] : null,
                    ['Total', dinero($grupo->sum('total'))],
                    ['Resta', dinero(max(0, $grupo->sum('saldo')))],
                ])),
                'terminos' => Ajuste::valorDe($m->taller_id, 'terminos_orden', Ajuste::TERMINOS_ORDEN),
                'pdf' => route('orden.pdf', $m->token),
            ];
        } else {
            /** @var RecepcionConsola $m */
            $datos = [
                'titulo' => 'Recepción de consola',
                'folio' => str_pad((string) $m->folio, 4, '0', STR_PAD_LEFT),
                'cliente' => $m->cliente,
                'filas' => array_values(array_filter([
                    ['Fecha', $m->created_at->format('d/m/Y')],
                    $m->modelo_color ? ['Consola', $m->modelo_color] : null,
                    $m->serie ? ['No. de serie', $m->serie] : null,
                    ['Servicio', $m->servicio],
                    $m->entrega_con ? ['Se entrega con', preg_replace('/\s*\n\s*/', ', ', trim($m->entrega_con))] : null,
                    $m->observaciones ? ['Observaciones', $m->observaciones] : null,
                    (float) $m->monto > 0 ? ['Monto', dinero($m->monto)] : null,
                    (float) $m->anticipo > 0 ? ['Resta', dinero($m->resta)] : null,
                    $m->fecha_entrega ? ['Fecha de entrega', $m->fecha_entrega->format('d/m/Y')] : null,
                    $m->garantia ? ['Garantía', $m->garantia] : null,
                ])),
                'terminos' => '',
                'pdf' => route('consola.pdf', $m->token),
            ];
        }

        return $datos + [
            'tipo' => $tipo,
            'taller' => $m->taller?->nombre,
            'logo_url' => $m->taller?->logoUrl(),
            'firmado' => $m->firmado_at ? ['fecha' => $m->firmado_at->format('d/m/Y H:i'), 'nombre' => $m->firma_nombre, 'imagen' => static::imagen($m)] : null,
        ];
    }
}
