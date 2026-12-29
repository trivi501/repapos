<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ErrorSistema;
use Illuminate\Http\Request;

/** Pantalla "Errores" del dueño del sistema. */
class ErrorController extends Controller
{
    public function index(Request $r)
    {
        $f = $r->validate([
            'estado' => ['nullable', 'in:pendientes,resueltos'],
            'origen' => ['nullable', 'in:web,servidor'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $q = addcslashes($f['q'] ?? '', '%_\\');
        $errores = ErrorSistema::with(['taller:id,nombre', 'user:id,name'])
            ->when(($f['estado'] ?? '') === 'resueltos', fn ($c) => $c->whereNotNull('resuelto_at'), fn ($c) => $c->whereNull('resuelto_at'))
            ->when($f['origen'] ?? null, fn ($c, $o) => $c->where('origen', $o))
            ->when($q !== '', fn ($c) => $c->where(fn ($s) => $s->where('mensaje', 'like', "%{$q}%")->orWhere('pantalla', 'like', "%{$q}%")->orWhere('tipo', 'like', "%{$q}%")))
            ->orderByDesc('ultima_vez')->orderByDesc('id')->paginate(25)
            ->through(fn (ErrorSistema $e) => [
                'talleres' => count($e->talleres ?? []),
                'taller' => $e->taller?->nombre,
                'usuario' => $e->user?->name,
            ] + $e->only(['id', 'origen', 'tipo', 'mensaje', 'pantalla', 'detalle', 'navegador', 'veces', 'primera_vez', 'ultima_vez', 'resuelto_at']));

        return response()->json(['errores' => $errores, 'pendientes' => ErrorSistema::whereNull('resuelto_at')->count(), 'dias' => ErrorSistema::DIAS]);
    }

    public function update(Request $r, ErrorSistema $error)
    {
        $d = $r->validate(['resuelto' => ['required', 'boolean']]);
        $error->update(['resuelto_at' => $d['resuelto'] ? now() : null]);

        return response()->json(['message' => $d['resuelto'] ? 'Marcado como resuelto. Si vuelve a salir, regresa a pendientes.' : 'Regresó a pendientes.']);
    }
}
