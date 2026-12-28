<?php

namespace App\Modules\ApiPublica\Http\Controllers\V1;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Publicacion\Models\ResultadoAgregado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API pública v1 — resultados agregados por corte.
 *
 * Filtros: ?corte= (por defecto el último publicado), ?nivel=, ?distrito=,
 * ?municipio=. Las filas de control (opcion_id NULL) se identifican con
 * `tipo_control`: no_registradas | nulos | total.
 *
 * MR/RP (CP-04): en diputaciones los agregados de distrito son solo MR; el
 * nivel entidad sí suma MR+RP (criterio Morelos del LEEME).
 */
class ResultadoController
{
    public function __invoke(Request $request, string $clave): JsonResponse
    {
        $eleccion = Eleccion::query()->where('clave', $clave)->first();

        abort_if($eleccion === null, 404, 'Elección no encontrada.');

        $corte = $this->resolverCorte($request, $eleccion);

        abort_if($corte === null, 404, 'Sin cortes publicados para esta elección.');

        $query = ResultadoAgregado::query()
            ->with(['opcion', 'distrito', 'municipio'])
            ->where('corte_id', $corte->id)
            ->where('election_id', $eleccion->id);

        if ($nivel = $request->query('nivel')) {
            $query->where('nivel', $nivel);
        }

        if ($distrito = $request->query('distrito')) {
            $query->where('id_distrito', (int) $distrito);
        }

        if ($municipio = $request->query('municipio')) {
            $query->where('id_municipio', (int) $municipio);
        }

        $filas = $query->orderBy('nivel')->orderBy('id_distrito')->orderBy('id_municipio')->orderBy('orden')->get();

        return response()->json([
            'data' => [
                'corte' => [
                    'id' => $corte->id,
                    'etiqueta' => $corte->etiqueta,
                    'fecha_hora' => $corte->fecha_hora->toIso8601String(),
                ],
                'resultados' => $filas->map(fn (ResultadoAgregado $f): array => $this->fila($f))->all(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function fila(ResultadoAgregado $fila): array
    {
        return [
            'nivel' => $fila->nivel,
            'id_distrito' => $fila->id_distrito,
            'distrito' => $fila->distrito?->nombre,
            'id_municipio' => $fila->id_municipio,
            'municipio' => $fila->municipio?->nombre,
            'opcion_id' => $fila->opcion_id,
            'id_candidatura' => $fila->opcion?->id_candidatura,
            'opcion' => $fila->opcion?->nombre,
            'tipo_control' => $fila->tipo_control,
            'votos' => $fila->votos,
            'porcentaje' => $fila->porcentaje,
            'actas_contabilizadas' => $fila->actas_contabilizadas,
        ];
    }

    private function resolverCorte(Request $request, Eleccion $eleccion): ?CortePublicacion
    {
        $query = CortePublicacion::query()
            ->where('election_id', $eleccion->id)
            ->where('estado', CortePublicacion::ESTADO_PUBLICADO);

        if ($corte = $request->query('corte')) {
            $query->where('id', (int) $corte);
        }

        return $query->orderByDesc('numero_corte')->first();
    }
}
