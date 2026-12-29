<?php

namespace App\Modules\Backoffice\Http\Controllers;

use App\Modules\Backoffice\Http\Controllers\Concerns\AutorizaPermisos;
use App\Modules\Operacion\Services\SaludService;
use Illuminate\Contracts\View\View;

/**
 * Dashboard de salud del sistema (Fase 6, §4.11 — Operación).
 *
 * Visible para roles con permiso operacion.monitoreo (devops_sre,
 * coordinación de operación). Misma fuente que `sistema:salud`: un solo
 * criterio de salud (SaludService::diagnostico).
 */
class SaludController
{
    use AutorizaPermisos;

    /**
     * GET /backoffice/salud
     */
    public function __invoke(SaludService $salud): View
    {
        $this->permiso('operacion.monitoreo');

        return view('backoffice.salud.index', [
            'diagnostico' => $salud->diagnostico(),
        ]);
    }
}
