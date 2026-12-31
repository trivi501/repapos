<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\RegistroController;
use App\Models\Bitacora;
use App\Models\SuscripcionPago;
use App\Models\Taller;
use App\Models\User;
use App\Support\Acceso;
use App\Support\ContrasenaTemporal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Panel del dueño del sistema: ver todos los talleres y activar, extender o suspender su acceso. */
class TallerController extends Controller
{
    public function index(Request $r)
    {
        $talleres = Taller::query()
            ->withCount('usuarios')
            ->addSelect(['telefonos_count' => DB::table('telefonos')->selectRaw('COUNT(*)')->whereColumn('taller_id', 'talleres.id')])
            ->addSelect(['ultimo_uso' => DB::table('telefonos')->selectRaw('MAX(created_at)')->whereColumn('taller_id', 'talleres.id')])
            ->withCount('referidos')
            ->with(['usuarios' => fn ($q) => $q->role(User::ROL_ADMIN)->orderBy('id'), 'referidoPor:id,nombre'])
            ->when($r->filled('q'), fn ($q) => $q->where('nombre', 'like', '%'.$r->input('q').'%'))
            ->orderByDesc('id')
            ->get();

        $vigentes = $talleres->filter->vigente();

        return response()->json([
            'talleres' => $talleres->map(fn (Taller $t) => [
                'id' => $t->id, 'nombre' => $t->nombre, 'whatsapp' => $t->whatsapp, 'notas' => $t->notas, 'estado' => $t->estado,
                'estado_texto' => $t->estadoTexto(), 'vigente' => $t->vigente(),
                'admin' => $t->usuarios->first()?->only(['id', 'name', 'usuario', 'email']),
                'usuarios_count' => $t->usuarios_count, 'telefonos_count' => $t->telefonos_count,
                'ultimo_uso' => $t->ultimo_uso, 'created_at' => $t->created_at,
                'codigo_referido' => $t->codigo_referido, 'referido_por' => $t->referidoPor?->only(['id', 'nombre']),
                'comision_porcentaje' => $t->comision_porcentaje, 'referidos_count' => $t->referidos_count,
            ])->values(),
            'resumen' => [
                'total' => $talleres->count(),
                'pagando' => $talleres->where('estado', Taller::ACTIVO)->filter->vigente()->count(),
                'en_prueba' => $talleres->where('estado', Taller::PRUEBA)->filter->vigente()->count(),
                'vencidos' => $talleres->count() - $vigentes->count(),
            ],
        ]);
    }

    public function update(Request $r, Taller $taller)
    {
        $d = $r->validate([
            'accion' => ['required', 'in:activar,extender_prueba,suspender,cortesia,notas,referido'],
            // lo que pagó cuando se activa a mano: queda en sus pagos y genera la comisión de quien lo recomendó
            'importe' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'referido_por_id' => ['nullable', 'integer', 'exists:talleres,id', Rule::notIn([$taller->id])],
            'comision_porcentaje' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'meses' => ['nullable', 'integer', 'min:1', 'max:36'],
            'dias' => ['nullable', 'integer', 'min:1', 'max:365'],
            'notas' => ['nullable', 'string', 'max:255'],
        ]);

        switch ($d['accion']) {
            case 'activar':
                // se suma a lo que ya tenga pagado (si sigue vigente) o desde hoy
                $base = $taller->estado === Taller::ACTIVO && $taller->pagado_hasta?->gte(today()) ? $taller->pagado_hasta : today();
                $taller->update(['estado' => Taller::ACTIVO, 'pagado_hasta' => $base->copy()->addMonths((int) ($d['meses'] ?? 1))]);
                $msg = "{$taller->nombre}: plan activo hasta ".$taller->pagado_hasta->format('d/m/Y').'.';
                if ((float) ($d['importe'] ?? 0) > 0) {
                    $pago = SuscripcionPago::manual($taller, (int) ($d['meses'] ?? 1), (float) $d['importe'], (string) config('venta.moneda', 'MXN'));
                    if ($pago->comision_importe) {
                        $msg .= ' Comisión para '.$taller->referidoPor->nombre.': $'.number_format($pago->comision_importe, 2).'.';
                    }
                }
                break;
            case 'extender_prueba':
                $base = $taller->prueba_hasta?->gte(today()) ? $taller->prueba_hasta : today();
                $taller->update(['estado' => Taller::PRUEBA, 'prueba_hasta' => $base->copy()->addDays((int) ($d['dias'] ?? 7))]);
                $msg = "{$taller->nombre}: prueba hasta ".$taller->prueba_hasta->format('d/m/Y').'.';
                break;
            case 'suspender':
                $taller->update(['estado' => Taller::SUSPENDIDO]);
                $msg = "{$taller->nombre} suspendido: ya no puede entrar (sus datos se conservan).";
                break;
            case 'cortesia':
                $taller->update(['estado' => Taller::CORTESIA]);
                $msg = "{$taller->nombre} con acceso de cortesía (sin vencimiento).";
                break;
            case 'referido':
                // quién lo recomendó y, si este taller recomienda, su porcentaje especial (vacío = el general)
                abort_if($this->esCiclo($taller, $d['referido_por_id'] ?? null), 422, 'Ese taller fue recomendado por este: no pueden recomendarse uno al otro.');
                $taller->update(['referido_por_id' => $d['referido_por_id'] ?? null, 'comision_porcentaje' => $d['comision_porcentaje'] ?? null]);
                $msg = 'Referido guardado.';
                break;
            default:
                $taller->update(['notas' => trim($d['notas'] ?? '')]);
                $msg = 'Notas guardadas.';
        }

        return response()->json(['message' => $msg]);
    }

    /** ¿Ponerle a $taller como padrino a $padrinoId haría que se recomienden en círculo? */
    private function esCiclo(Taller $taller, ?int $padrinoId): bool
    {
        for ($i = 0; $padrinoId && $i < 50; $i++) {
            if ($padrinoId === $taller->id) {
                return true;
            }
            $padrinoId = Taller::whereKey($padrinoId)->value('referido_por_id');
        }

        return false;
    }

    /** Da de alta un taller en prueba con su administrador; la contraseña se regresa una sola vez, para mandársela por WhatsApp. */
    public function store(Request $r)
    {
        $password = ContrasenaTemporal::generar();
        // basta con un usuario: el correo es opcional
        $user = RegistroController::crear(['password' => $password] + Acceso::validar($r, RegistroController::reglas($r) + ['referido_por_id' => ['nullable', 'integer', 'exists:talleres,id']], null, RegistroController::MENSAJES));

        return response()->json(['message' => "Taller {$user->taller->nombre} dado de alta."]
            + ContrasenaTemporal::datos($user, $password, 'tu cuenta de '.config('venta.producto').' ya está lista')
            + ['numero' => (string) $user->taller->whatsapp], 201)->header('Cache-Control', 'no-store');
    }

    /** Contraseña nueva al azar para un administrador del taller; se regresa una sola vez, para mandársela por WhatsApp. */
    public function restablecer(Request $r, Taller $taller, User $user)
    {
        abort_unless($user->taller_id === $taller->id && $user->hasRole(User::ROL_ADMIN), 404);
        abort_if($user->esSuperadmin(), 422, 'La contraseña del dueño del sistema se cambia en Mi perfil y contraseña.');

        $datos = ContrasenaTemporal::poner($user);
        // queda en la bitácora del taller, para que sepan que no fue nadie de ellos
        $b = new Bitacora(['tipo' => 'usuarios', 'descripcion' => "Soporte de RepaPOS restableció la contraseña de {$user->name}.", 'datos' => ['usuario_id' => $user->id], 'ip' => $r->ip()]);
        $b->taller_id = $taller->id;
        $b->save();

        return response()->json($datos + ['numero' => (string) $taller->whatsapp])->header('Cache-Control', 'no-store');
    }
}
