<?php

namespace App\Modules\Backoffice\Http\Controllers;

use App\Modules\Actas\Models\Acta;
use App\Modules\Actas\Services\ActaStateMachine;
use App\Modules\Backoffice\Http\Controllers\Concerns\AutorizaPermisos;
use App\Modules\Catalogos\Models\Eleccion;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Listado de actas del backoffice (Fase 2). Filtros por estado y elección.
 */
class ActasIndexController
{
    use AutorizaPermisos;

    public function __invoke(Request $request): View
    {
        $this->permiso('actas.consultar');

        $actas = Acta::query()
            ->with(['eleccion', 'casilla', 'actaEsperada.casilla'])
            ->when($request->filled('estado'), fn ($q) => $q->where('estado', (string) $request->input('estado')))
            ->when($request->filled('eleccion'), fn ($q) => $q->where('election_id', $request->integer('eleccion')))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('backoffice.actas.index', [
            'actas' => $actas,
            'elecciones' => Eleccion::query()->orderBy('clave')->get(),
            'estados' => array_keys(ActaStateMachine::TRANSICIONES),
        ]);
    }
}
