<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Modules\Portal\Services\PortalService;
use Illuminate\Contracts\View\View;

/**
 * Portal público — portada (Fase 4, Gate 4).
 *
 * Elecciones activas con su último corte publicado e indicadores del
 * resumen. Lee exclusivamente de pub vía PortalService (RD-065).
 */
class PortalController
{
    public function __invoke(PortalService $portal): View
    {
        return view('portal.inicio', [
            'portada' => $portal->portada(),
        ]);
    }
}
