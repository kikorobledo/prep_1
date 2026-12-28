<?php

namespace App\Modules\Publicacion\Services;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Publicacion\Models\ResultadoAgregado;

/**
 * Conciliación interna de un corte (Gate 3, CP-07).
 *
 * Recalcula desde oltp los indicadores del resumen y los totales de agregados
 * y los compara contra lo persistido en pub. Cualquier diferencia se reporta
 * (no se corrige automáticamente: la publicación es inmutable — CP-10 — y una
 * corrección exige un nuevo corte versionado).
 *
 * Nota: la conciliación contra los CSV de referencia del prototipo requiere
 * los CSV del expediente (no están en el repo); aquí la conciliación es
 * interna (resumen/agregados vs recálculo desde oltp).
 */
class ConciliacionService
{
    public function __construct(
        private readonly PublicacionService $publicacion,
    ) {}

    /**
     * @return array{concilia: bool, diferencias: list<array<string, mixed>>}
     */
    public function conciliar(CortePublicacion $corte): array
    {
        $diferencias = [];

        $resumen = $corte->resumen;

        if ($resumen === null) {
            $diferencias[] = [
                'campo' => 'resumen',
                'persistido' => null,
                'recalculado' => 'faltante',
            ];

            return ['concilia' => false, 'diferencias' => $diferencias];
        }

        // 1. Resumen vs recálculo desde oltp.
        $esperado = $this->publicacion->calcularIndicadores($corte->eleccion);

        foreach ($esperado as $campo => $valor) {
            $actual = $resumen->{$campo};

            if (is_float($valor)) {
                $ok = abs((float) $actual - $valor) < 0.00005;
            } else {
                $ok = (int) $actual === (int) $valor;
            }

            if (! $ok) {
                $diferencias[] = [
                    'campo' => $campo,
                    'persistido' => $actual,
                    'recalculado' => $valor,
                ];
            }
        }

        // 2. Totales de agregados (filas de control 'total') vs C_CS del resumen.
        $totalAgregado = (int) ResultadoAgregado::query()
            ->where('corte_id', $corte->id)
            ->where('tipo_control', ResultadoAgregado::CONTROL_TOTAL)
            ->whereIn('nivel', $this->nivelesDelResumen($corte))
            ->sum('votos');

        $cCs = (int) $resumen->total_votos_c_cs;

        if ($totalAgregado !== $cCs) {
            $diferencias[] = [
                'campo' => 'agregados_vs_resumen',
                'persistido' => $totalAgregado,
                'recalculado' => $cCs,
            ];
        }

        return ['concilia' => $diferencias === [], 'diferencias' => $diferencias];
    }

    /**
     * Niveles cuyas filas de control deben sumarse una sola vez (evita el
     * doble conteo cuando un corte de DIP_LOC genera distrito + entidad).
     *
     * @return list<string>
     */
    private function nivelesDelResumen(CortePublicacion $corte): array
    {
        return match ($corte->eleccion->clave) {
            Eleccion::GUBERNATURA => ['entidad'],
            // En diputaciones el nivel entidad ya suma MR+RP = C_CS; el nivel
            // distrito (solo MR) se excluye para no duplicar.
            Eleccion::DIPUTACIONES => ['entidad'],
            default => ['municipio'],
        };
    }
}
