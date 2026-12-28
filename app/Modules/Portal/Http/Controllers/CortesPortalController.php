<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Modules\Portal\Services\PortalService;
use Illuminate\Contracts\View\View;

/**
 * Portal público — cortes de publicación (Fase 4).
 *
 * Historial versionado de cortes con fecha/hora, estado y hash de paquete:
 * la trazabilidad de cada actualización (≥3/hora en jornada, PTO).
 */
class CortesPortalController
{
    public function __invoke(string $clave, PortalService $portal): View
    {
        $eleccion = $portal->eleccion($clave);

        abort_if($eleccion === null, 404, 'Elección no encontrada.');

        $cortes = $portal->cortes($eleccion);

        return view('portal.cortes', [
            'eleccion' => $eleccion,
            'cortes' => $cortes->map(fn ($corte) => [
                'corte' => $corte,
                'actas' => $corte->actasPublicadas()->count(),
                'archivos' => $corte->archivos()->count(),
            ]),
        ]);
    }
}
