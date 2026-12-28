<?php

namespace App\Modules\Catalogos\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Control de cobertura territorial (DER D-09, plan §4.1).
 *
 * Gate previo a publicación: bloquea cortes con catálogos inconsistentes.
 * Previene repetir el hallazgo CHERÁN (H-02/DB-01: 112 municipios en catálogo
 * vs 113 en la interfaz).
 *
 * [ABIERTO-01] La regla de cobertura de CHERÁN (ID 24) debe ratificarse con
 * DEOE/COTAPREP antes del Gate 0.
 */
class CoberturaService
{
    /**
     * Municipios del catálogo sin casillas registradas.
     *
     * @return Collection<int, \stdClass>
     */
    public function municipiosSinCasillas(): Collection
    {
        return DB::table('v_municipios_sin_casillas')->get();
    }

    /**
     * Cobertura por municipio: casillas y actas esperadas.
     *
     * @return Collection<int, \stdClass>
     */
    public function cobertura(): Collection
    {
        return DB::table('v_cobertura_territorial')->get();
    }

    /**
     * ¿La cobertura es consistente para publicar? Condición: todo municipio del
     * catálogo tiene al menos una casilla (o la excepción está justificada
     * institucionalmente — [ABIERTO-01]).
     */
    public function esConsistente(): bool
    {
        return $this->municipiosSinCasillas()->isEmpty();
    }
}
