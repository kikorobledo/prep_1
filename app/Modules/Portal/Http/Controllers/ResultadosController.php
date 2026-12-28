<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Modules\Portal\Services\PortalService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Portal público — resultados por elección (Fase 4).
 *
 * Consulta por cargo con filtros territoriales y de corte; URL compartible
 * (parámetros de query). En diputaciones muestra las dos vistas del criterio
 * Morelos (CP-04): distrito solo MR y entidad MR+RP. Porcentajes tal cual se
 * publicaron (truncados a 4 decimales, ABIERTO-03).
 */
class ResultadosController
{
    public function __invoke(Request $request, string $clave, PortalService $portal): View
    {
        $eleccion = $portal->eleccion($clave);

        abort_if($eleccion === null, 404, 'Elección no encontrada.');

        $corte = $portal->corte($eleccion, $request->integer('corte') ?: null);

        abort_if($corte === null, 404, 'Sin cortes publicados para esta elección.');

        $filtros = [
            'nivel' => $request->query('nivel'),
            'id_distrito' => $request->query('distrito'),
            'id_municipio' => $request->query('municipio'),
        ];

        $resultados = $portal->resultados($corte, $filtros);

        return view('portal.resultados', [
            'eleccion' => $eleccion,
            'corte' => $corte,
            'cortes' => $portal->cortes($eleccion),
            'resultados' => $resultados,
            'resumen' => $corte->resumen,
            'filtros' => $filtros,
        ]);
    }
}
