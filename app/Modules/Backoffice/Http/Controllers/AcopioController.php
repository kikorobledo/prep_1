<?php

namespace App\Modules\Backoffice\Http\Controllers;

use App\Modules\Actas\Models\Acta;
use App\Modules\Actas\Services\RecepcionActaService;
use App\Modules\Backoffice\Http\Controllers\Concerns\AutorizaPermisos;
use App\Modules\Catalogos\Models\ActaEsperada;
use App\Modules\Catalogos\Models\Eleccion;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Recepción y acopio de actas en CATD (Fase 2).
 *
 * Dos vías: acta del catálogo (acta_esperada) o acta FUERA DE CATÁLOGO con
 * ubicación descriptiva manual (D-03/CP-08).
 */
class AcopioController
{
    use AutorizaPermisos;

    public function __construct(
        private readonly RecepcionActaService $recepcion,
    ) {}

    public function formulario(Request $request): View
    {
        $this->permiso('acopio.ejecutar');

        $recibidas = Acta::query()
            ->whereNotNull('acta_esperada_id')
            ->pluck('acta_esperada_id');

        return view('backoffice.acopio.formulario', [
            'elecciones' => Eleccion::query()->where('activa', true)->orderBy('clave')->get(),
            'esperadas' => ActaEsperada::query()
                ->with(['casilla.municipio', 'eleccion'])
                ->whereNotIn('id', $recibidas)
                ->when($request->filled('eleccion'), fn ($q) => $q->where('election_id', $request->integer('eleccion')))
                ->orderBy('id')
                ->limit(200)
                ->get(),
        ]);
    }

    public function guardar(Request $request): RedirectResponse
    {
        $usuario = $this->permiso('acopio.ejecutar');

        $datos = $request->validate([
            'modo' => ['required', Rule::in(['catalogo', 'fuera_catalogo'])],
            'acta_esperada_id' => ['required_if:modo,catalogo', 'nullable', 'exists:cat_actas_esperadas,id'],
            'election_id' => ['required_if:modo,fuera_catalogo', 'nullable', 'exists:cat_elecciones,id'],
            'tipo_acta' => ['required_if:modo,fuera_catalogo', 'nullable', Rule::in(['MR', 'RP'])],
            'ubicacion_descriptiva' => ['required_if:modo,fuera_catalogo', 'nullable', 'string', 'max:500'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'fecha_acopio' => ['nullable', 'date'],
        ], [
            'acta_esperada_id.required_if' => 'Seleccione el acta esperada recibida.',
            'ubicacion_descriptiva.required_if' => 'Describa la ubicación del acta fuera de catálogo.',
        ]);

        $fecha = isset($datos['fecha_acopio'])
            ? Carbon::parse($datos['fecha_acopio'])
            : null;

        $acta = ($datos['modo'] === 'catalogo')
            ? $this->recepcion->recibirEsperada(
                ActaEsperada::query()->whereKey($datos['acta_esperada_id'])->firstOrFail(),
                $fecha,
                $usuario,
            )
            : $this->recepcion->recibirFueraDeCatalogo(
                (int) $datos['election_id'],
                (string) $datos['tipo_acta'],
                (string) $datos['ubicacion_descriptiva'],
                $fecha,
                $usuario,
                $datos['observaciones'] ?? null,
            );

        return redirect()
            ->route('backoffice.actas.detalle', $acta)
            ->with('exito', "Acta {$acta->clave_acta} acopiada (estado: {$acta->estado}).");
    }
}
