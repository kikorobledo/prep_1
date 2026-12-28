<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Portal\Services\PortalService;
use Illuminate\Contracts\View\View;

/**
 * Portal público — guía de lectura y descargas (Fase 4).
 *
 * Cómo se forma el PREP, reglas de contabilización y agregación, verificación
 * de hashes SHA-256, Formato 18.5 y enlaces a la API pública y a los
 * paquetes de descarga.
 */
class GuiaController
{
    public function __invoke(PortalService $portal): View
    {
        $elecciones = Eleccion::query()->where('activa', true)->orderBy('clave')->get();

        return view('portal.guia', [
            'elecciones' => $elecciones,
            'archivosPorEleccion' => $elecciones
                ->mapWithKeys(fn (Eleccion $e) => [$e->clave => $portal->archivos($e)]),
        ]);
    }
}
