<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\User;
use App\Support\Acceso;
use App\Support\ContrasenaTemporal;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** El administrador de cada taller da de alta y de baja a su gente (solo ve los usuarios de su taller). */
class UserController extends Controller
{
    public function index(Request $request)
    {
        $usuarios = User::query()
            ->where('taller_id', $request->user()->taller_id)
            ->with(['roles:id,name', 'sucursal:id,nombre', 'permissions:id,name'])
            ->when($request->query('buscar'), function ($query, $buscar) {
                $query->where(function ($q) use ($buscar) {
                    $q->where('name', 'like', "%{$buscar}%")
                        ->orWhere('usuario', 'like', "%{$buscar}%")
                        ->orWhere('email', 'like', "%{$buscar}%");
                });
            })
            ->orderBy('name')
            ->paginate($request->integer('por_pagina', 15))
            ->through(function (User $u) {
                $u->setAttribute('panel', $u->permissions->pluck('name')->intersect(PanelController::GRAFICAS)->values());

                return $u->unsetRelation('permissions');
            });

        return response()->json($usuarios);
    }

    /** Reglas comunes: la sucursal debe ser de su taller y solo el dueño del sistema puede otorgar el rol Superadmin. */
    private function reglas(Request $request): array
    {
        $roles = Rule::exists('roles', 'name');

        return [
            'name' => ['required', 'string', 'max:255'],
            'roles' => ['array'],
            'roles.*' => ['string', $roles, $request->user()->esSuperadmin() ? 'string' : Rule::notIn([User::ROL_SUPERADMIN])],
            'sucursal_id' => ['nullable', Rule::exists('sucursales', 'id')->where('taller_id', $request->user()->taller_id)],
            'panel' => ['array'],
            'panel.*' => ['string', Rule::in(PanelController::GRAFICAS)],
        ];
    }

    /** Gráficas elegidas para este usuario. Solo se puede dar o quitar lo que uno mismo puede ver. */
    private function asignarGraficas(Request $request, User $usuario, ?array $graficas): void
    {
        if ($graficas === null) {
            return;
        }
        foreach (PanelController::GRAFICAS as $grafica) {
            if (! $request->user()->can($grafica)) {
                continue;
            }
            in_array($grafica, $graficas, true) ? $usuario->givePermissionTo($grafica) : $usuario->revokePermissionTo($grafica);
        }
    }

    public function store(Request $request)
    {
        $datos = Acceso::validar($request, $this->reglas($request) + ['password' => ['required', Password::min(8)]]);

        $usuario = User::create([
            'name' => $datos['name'],
            'usuario' => $datos['usuario'],
            'email' => $datos['email'],
            'password' => $datos['password'],
            'taller_id' => $request->user()->taller_id,
            'sucursal_id' => $datos['sucursal_id'] ?? null,
        ]);

        $usuario->syncRoles($datos['roles'] ?? []);
        $this->asignarGraficas($request, $usuario, $datos['panel'] ?? null);
        Bitacora::registrar('usuarios', "Creó el usuario {$usuario->name} ({$usuario->acceso()}) con rol "
            .($usuario->getRoleNames()->implode(', ') ?: 'ninguno').'.', ['usuario_id' => $usuario->id]);

        return response()->json($usuario->load('roles:id,name'), 201);
    }

    public function show(Request $request, User $user)
    {
        $this->mismoTaller($request, $user);

        return response()->json($user->load('roles:id,name'));
    }

    public function update(Request $request, User $user)
    {
        $this->puedeModificar($request, $user);

        $datos = Acceso::validar($request, $this->reglas($request) + ['password' => ['nullable', Password::min(8)]], $user);

        $roles = $datos['roles'] ?? [];
        if ($user->is($request->user()) && $user->hasRole(User::ROL_ADMIN) && ! in_array(User::ROL_ADMIN, $roles, true)) {
            return response()->json(['message' => 'No puedes quitarte a ti mismo el permiso de administrador.'], 422);
        }

        $rolesAntes = $user->getRoleNames()->sort()->values()->all();
        $user->fill(['name' => $datos['name'], 'usuario' => $datos['usuario'], 'email' => $datos['email'], 'sucursal_id' => $datos['sucursal_id'] ?? null]);
        if (! empty($datos['password'])) {
            $user->password = $datos['password'];
        }
        $cambios = array_keys($user->getDirty());
        $user->save();

        // el rol Superadmin de un usuario no se puede perder desde este formulario
        if ($user->esSuperadmin() && ! in_array(User::ROL_SUPERADMIN, $roles, true)) {
            $roles[] = User::ROL_SUPERADMIN;
        }
        $user->syncRoles($roles);
        $this->asignarGraficas($request, $user, $datos['panel'] ?? null);

        $rolesAhora = $user->load('roles')->getRoleNames()->sort()->values()->all();
        $que = array_values(array_filter([
            in_array('name', $cambios, true) ? 'el nombre' : null,
            in_array('usuario', $cambios, true) ? 'el usuario para entrar' : null,
            in_array('email', $cambios, true) ? 'el correo' : null,
            in_array('password', $cambios, true) ? 'la contraseña' : null,
            in_array('sucursal_id', $cambios, true) ? 'la sucursal' : null,
            $rolesAntes !== $rolesAhora ? 'el rol ('.(implode(', ', $rolesAntes) ?: 'ninguno').' → '.(implode(', ', $rolesAhora) ?: 'ninguno').')' : null,
        ]));
        if ($que) {
            Bitacora::registrar('usuarios', "Cambió a {$user->name}: ".implode(', ', $que).'.', ['usuario_id' => $user->id]);
        }

        return response()->json($user->load('roles:id,name'));
    }

    /** Le pone una contraseña al azar y la regresa una sola vez, para mandársela por WhatsApp. */
    public function restablecer(Request $request, User $user)
    {
        $this->puedeModificar($request, $user);
        abort_if($user->is($request->user()), 422, 'La tuya se cambia en Mi perfil y contraseña.');

        $datos = ContrasenaTemporal::poner($user);
        Bitacora::registrar('usuarios', "Restableció la contraseña de {$user->name}.", ['usuario_id' => $user->id]);

        return response()->json($datos)->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, User $user)
    {
        $this->puedeModificar($request, $user);

        if ($request->user()->id === $user->id) {
            return response()->json(['message' => 'No puedes eliminar tu propio usuario.'], 422);
        }

        Bitacora::registrar('usuarios', "Eliminó el usuario {$user->name} ({$user->acceso()}).", ['usuario_id' => $user->id]);
        $user->delete();

        return response()->json(null, 204);
    }

    private function mismoTaller(Request $request, User $usuario): void
    {
        abort_unless($usuario->taller_id === $request->user()->taller_id, 404);
    }

    /** Un administrador no puede cambiarle la contraseña ni borrar al dueño del sistema. */
    private function puedeModificar(Request $request, User $usuario): void
    {
        $this->mismoTaller($request, $usuario);
        abort_if($usuario->esSuperadmin() && ! $request->user()->esSuperadmin(), 403, 'No puedes modificar al dueño del sistema.');
    }
}
