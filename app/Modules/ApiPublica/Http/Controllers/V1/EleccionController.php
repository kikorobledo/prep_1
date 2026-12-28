<?php

namespace App\Modules\ApiPublica\Http\Controllers\V1;

use App\Modules\Catalogos\Models\Eleccion;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * API pública v1 — catálogo de elecciones (referencia).
 *
 * Lectura de solo catálogo (cat): los resultados del portal viven en pub y se
 * sirven desde los controladores de cortes/resultados. RD-073: rate limiting
 * vía throttle:api en routes/api.php.
 */
class EleccionController
{
    public function __invoke(): JsonResponse
    {
        $elecciones = Cache::remember('api:v1:elecciones', 300, fn () => Eleccion::query()
            ->where('activa', true)
            ->orderBy('clave')
            ->get(['id', 'clave', 'nombre', 'cargo', 'incluye_rp', 'fecha_jornada'])
            ->map(fn (Eleccion $e): array => [
                'clave' => $e->clave,
                'nombre' => $e->nombre,
                'cargo' => $e->cargo,
                'incluye_rp' => $e->incluye_rp,
                'fecha_jornada' => $e->fecha_jornada?->toDateString(),
            ])
            ->all());

        return response()->json(['data' => $elecciones]);
    }
}
