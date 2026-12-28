<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Modules\Portal\Services\PortalService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Portal público — actas publicadas y "Tu Sección" (Fase 4).
 *
 * Listado con búsqueda por clave de acta o por casilla (la ciudadanía
 * encuentra el acta de su casilla). El detalle muestra el snapshot
 * congelado tal como se publicó (estructura 18.5 + hash) y el visor de la
 * imagen digitalizada servida por la API pública con verificación de hash.
 */
class ActasPortalController
{
    /**
     * GET /portal/elecciones/{clave}/actas
     */
    public function index(Request $request, string $clave, PortalService $portal): View
    {
        $eleccion = $portal->eleccion($clave);

        abort_if($eleccion === null, 404, 'Elección no encontrada.');

        $filtros = [
            'clave_acta' => $request->query('acta'),
            'clave_casilla' => $request->query('casilla'),
        ];

        return view('portal.actas', [
            'eleccion' => $eleccion,
            'actas' => $portal->actas($eleccion, $filtros),
            'filtros' => $filtros,
        ]);
    }

    /**
     * GET /portal/elecciones/{clave}/actas/{claveActa}
     */
    public function show(string $clave, string $claveActa, PortalService $portal): View
    {
        $eleccion = $portal->eleccion($clave);

        abort_if($eleccion === null, 404, 'Elección no encontrada.');

        $publicada = $portal->acta($eleccion, $claveActa);

        abort_if($publicada === null, 404, 'Acta no publicada.');

        $snapshot = $publicada->datos_snapshot;

        return view('portal.acta', [
            'eleccion' => $eleccion,
            'publicada' => $publicada,
            'snapshot' => $snapshot,
            'tieneImagen' => ! empty($snapshot['IMAGEN_RUTA']),
            'urlImagen' => route('api.v1.actas.imagen', ['clave' => $clave, 'claveActa' => $claveActa]),
        ]);
    }
}
