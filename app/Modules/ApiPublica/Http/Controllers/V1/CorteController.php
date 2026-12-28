<?php

namespace App\Modules\ApiPublica\Http\Controllers\V1;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Publicacion\Models\ResumenCorte;
use Illuminate\Http\JsonResponse;

/**
 * API pública v1 — cortes de publicación y su resumen.
 *
 * Solo cortes en estado `publicado` (los `generando`/`cerrado` no se
 * exponen). Lee exclusivamente de pub (cat solo para la clave de elección).
 */
class CorteController
{
    /**
     * GET /api/v1/elecciones/{clave}/cortes
     */
    public function index(string $clave): JsonResponse
    {
        $eleccion = $this->eleccion($clave);

        $cortes = CortePublicacion::query()
            ->where('election_id', $eleccion->id)
            ->where('estado', CortePublicacion::ESTADO_PUBLICADO)
            ->orderByDesc('numero_corte')
            ->get();

        return response()->json([
            'data' => $cortes->map(fn (CortePublicacion $c): array => [
                'id' => $c->id,
                'numero_corte' => $c->numero_corte,
                'etiqueta' => $c->etiqueta,
                'fecha_hora' => $c->fecha_hora->toIso8601String(),
                'estado' => $c->estado,
                'hash_paquete' => $c->hash_paquete,
            ])->all(),
        ]);
    }

    /**
     * GET /api/v1/elecciones/{clave}/cortes/{corte}/resumen
     */
    public function resumen(string $clave, int $corte): JsonResponse
    {
        $eleccion = $this->eleccion($clave);

        $resumen = ResumenCorte::query()
            ->where('corte_id', $corte)
            ->whereHas('corte', fn ($q) => $q->where('election_id', $eleccion->id)
                ->where('estado', CortePublicacion::ESTADO_PUBLICADO))
            ->first();

        abort_if($resumen === null, 404, 'Resumen de corte no encontrado.');

        return response()->json(['data' => [
            'corte_id' => $resumen->corte_id,
            'actas_esperadas' => $resumen->actas_esperadas,
            'actas_registradas' => $resumen->actas_registradas,
            'actas_fuera_catalogo' => $resumen->actas_fuera_catalogo,
            'actas_capturadas' => $resumen->actas_capturadas,
            'porcentaje_capturadas' => $resumen->porcentaje_capturadas,
            'actas_contabilizadas' => $resumen->actas_contabilizadas,
            'porcentaje_contabilizadas' => $resumen->porcentaje_contabilizadas,
            'actas_no_contabilizadas' => $resumen->actas_no_contabilizadas,
            'lista_nominal_actas_contabilizadas' => $resumen->lista_nominal_actas_contabilizadas,
            'total_votos_mr' => $resumen->total_votos_mr,
            'total_votos_rp' => $resumen->total_votos_rp,
            'total_votos_c_cs' => $resumen->total_votos_c_cs,
            'total_votos_s_cs' => $resumen->total_votos_s_cs,
            'porcentaje_participacion' => $resumen->porcentaje_participacion,
        ]]);
    }

    private function eleccion(string $clave): Eleccion
    {
        $eleccion = Eleccion::query()->where('clave', $clave)->first();

        abort_if($eleccion === null, 404, 'Elección no encontrada.');

        return $eleccion;
    }
}
