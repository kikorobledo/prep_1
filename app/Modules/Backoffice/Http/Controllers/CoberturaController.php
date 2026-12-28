<?php

namespace App\Modules\Backoffice\Http\Controllers;

use App\Modules\Catalogos\Services\CoberturaService;
use Illuminate\Contracts\View\View;

/**
 * Control de cobertura territorial (Backoffice, Fase 1).
 *
 * Muestra la cobertura por municipio (casillas y actas esperadas) y los
 * municipios del catálogo sin casillas: gate previo a publicación (D-09,
 * hallazgo CHERÁN H-02/DB-01).
 */
class CoberturaController
{
    public function __invoke(CoberturaService $cobertura): View
    {
        return view('backoffice.cobertura', [
            'cobertura' => $cobertura->cobertura(),
            'sinCasillas' => $cobertura->municipiosSinCasillas(),
            'consistente' => $cobertura->esConsistente(),
        ]);
    }
}
