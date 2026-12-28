<?php

namespace App\Modules\Publicacion\Services;

use App\Modules\Actas\Models\Acta;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Catalogos\Models\OpcionVoto;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Publicacion\Models\ResultadoAgregado;
use App\Modules\Publicacion\Support\Porcentajes;
use Illuminate\Support\Collection;

/**
 * Motor de agregación de la publicación (Fase 3).
 *
 * Reglas aplicadas (plan §2.2, CP-04/CP-06/CP-07):
 *  - Solo suman actas CONTABILIZADAS (contabilizada = true). Las actas no
 *    contabilizadas y las fuera de catálogo se publican (snapshot) pero NO
 *    suman a los agregados.
 *  - MR y RP separados (CP-04): en Diputaciones los agregados de distrito
 *    usan solo actas MR; el resumen general de entidad sí muestra MR+RP
 *    (criterio Morelos del LEEME). No se duplican votos.
 *  - Porcentajes truncados a 4 decimales, nunca redondeados (ABIERTO-03/H-06,
 *    CP-06): Porcentajes::porcentajeTruncado con aritmética entera.
 *  - TOTAL_VOTOS_CALCULADO como base (no TOTAL_VOTOS_ASENTADO).
 *
 * Niveles por elección: GUB → entidad · DIP_LOC → distrito (+ entidad
 * MR+RP) · AYUN → municipio. Territorios sin dato (FK NULL en casillas de
 * demo) se agregan bajo la clave NULL y se documentan.
 */
class AgregacionService
{
    /**
     * Genera las filas de pub_resultados_agregados del corte.
     */
    public function agregar(CortePublicacion $corte): void
    {
        $eleccion = $corte->eleccion;

        $actas = $this->actasContabilizadas($eleccion);

        $opciones = OpcionVoto::query()
            ->where('election_id', $eleccion->id)
            ->orderBy('id')
            ->get();

        match ($eleccion->clave) {
            Eleccion::GUBERNATURA => $this->agregarPorGrupo(
                $corte, $eleccion, 'entidad', $actas,
                fn (Acta $a): array => [null, null],
                $opciones,
            ),
            Eleccion::DIPUTACIONES => $this->agregarDiputaciones($corte, $eleccion, $actas, $opciones),
            default => $this->agregarPorGrupo(
                $corte, $eleccion, 'municipio', $actas,
                fn (Acta $a): array => [$a->casilla?->distrito_id, $a->casilla?->municipio_id],
                $opciones,
            ),
        };
    }

    /**
     * Diputaciones: distrito solo con MR + entidad con MR+RP (CP-04).
     *
     * @param  Collection<int, Acta>  $actas
     * @param  Collection<int, OpcionVoto>  $opciones
     */
    private function agregarDiputaciones(CortePublicacion $corte, Eleccion $eleccion, Collection $actas, Collection $opciones): void
    {
        $mr = $actas->where('tipo_acta', 'MR');
        $rp = $actas->where('tipo_acta', 'RP');

        // Filas de distrito: MR únicamente (RP solo procede en casillas
        // especiales y el resumen distrital del LEEME es MR).
        $this->agregarPorGrupo(
            $corte, $eleccion, 'distrito', $mr,
            fn (Acta $a): array => [$a->casilla?->distrito_id, null],
            $opciones,
        );

        // Resumen general de entidad: MR+RP (criterio Morelos del LEEME).
        $this->agregarPorGrupo(
            $corte, $eleccion, 'entidad', $actas,
            fn (Acta $a): array => [null, null],
            $opciones,
        );
    }

    /**
     * @param  Collection<int, Acta>  $actas
     * @param  Collection<int, OpcionVoto>  $opciones
     * @param  callable(Acta): array{0: int|null, 1: int|null}  $claveGrupo
     */
    private function agregarPorGrupo(
        CortePublicacion $corte,
        Eleccion $eleccion,
        string $nivel,
        Collection $actas,
        callable $claveGrupo,
        Collection $opciones,
    ): void {
        $grupos = $actas->groupBy(fn (Acta $acta): string => implode('-', array_map(
            static fn ($v): string => $v === null ? 'null' : (string) $v,
            $claveGrupo($acta),
        )));

        foreach ($grupos as $grupo) {
            [$idDistrito, $idMunicipio] = $claveGrupo($grupo->first());

            $totales = $this->totalesDelGrupo($grupo, $opciones);
            $totalGeneral = $totales['total'];
            $numActas = $grupo->count();

            $filas = [];
            $orden = 0;

            foreach ($opciones as $opcion) {
                $orden++;
                // Precargado en totalesDelGrupo: la clave siempre existe.
                $votos = $totales['opciones'][$opcion->id];

                $filas[] = [
                    'corte_id' => $corte->id,
                    'election_id' => $eleccion->id,
                    'nivel' => $nivel,
                    'id_distrito' => $idDistrito,
                    'id_municipio' => $idMunicipio,
                    'opcion_id' => $opcion->id,
                    'tipo_control' => null,
                    'votos' => $votos,
                    'porcentaje' => Porcentajes::porcentajeTruncado($votos, $totalGeneral),
                    'actas_contabilizadas' => $numActas,
                    'orden' => $orden,
                ];
            }

            // Filas de control (opcion_id NULL, discriminador tipo_control —
            // DEV-04 en docs/DESVIACIONES_MYSQL.md).
            foreach ([
                ResultadoAgregado::CONTROL_NO_REGISTRADAS => $totales['no_registradas'],
                ResultadoAgregado::CONTROL_NULOS => $totales['nulos'],
                ResultadoAgregado::CONTROL_TOTAL => $totalGeneral,
            ] as $tipoControl => $votos) {
                $filas[] = [
                    'corte_id' => $corte->id,
                    'election_id' => $eleccion->id,
                    'nivel' => $nivel,
                    'id_distrito' => $idDistrito,
                    'id_municipio' => $idMunicipio,
                    'opcion_id' => null,
                    'tipo_control' => $tipoControl,
                    'votos' => $votos,
                    'porcentaje' => Porcentajes::porcentajeTruncado($votos, $totalGeneral),
                    'actas_contabilizadas' => $numActas,
                    'orden' => null,
                ];
            }

            ResultadoAgregado::query()->insert($filas);
        }
    }

    /**
     * Actas contabilizadas (CONTABILIZADA=1) de la elección con su última
     * captura.
     *
     * @return Collection<int, Acta>
     */
    private function actasContabilizadas(Eleccion $eleccion): Collection
    {
        return Acta::query()
            ->where('election_id', $eleccion->id)
            ->where('contabilizada', true)
            ->with(['casilla', 'capturas' => fn ($q) => $q->orderByDesc('intento')->limit(1)])
            ->get();
    }

    /**
     * Sumas del grupo: por opción, no_registradas, nulos y total.
     *
     * Precarga todas las opciones del catálogo en 0: el consumidor lee sin
     * comprobaciones. Claves ENTERAS: PHP normaliza las claves numéricas de
     * JSON/arrays a int, y las capturas llegan con opcion_id como clave.
     * Una opción de captura fuera del catálogo de la elección no publica fila;
     * sus votos sí cuentan en el total general (TOTAL_VOTOS_CALCULADO es la
     * suma de la captura).
     *
     * @param  Collection<int, Acta>  $grupo
     * @param  Collection<int, OpcionVoto>  $opciones
     * @return array{opciones: array<int, int>, no_registradas: int, nulos: int, total: int}
     */
    private function totalesDelGrupo(Collection $grupo, Collection $opciones): array
    {
        $votosPorOpcion = [];

        foreach ($opciones as $opcion) {
            $votosPorOpcion[$opcion->id] = 0;
        }

        $noRegistradas = 0;
        $nulos = 0;
        $total = 0;

        foreach ($grupo as $acta) {
            $captura = $acta->capturas->first();
            $datos = $captura !== null ? $captura->datos : [];

            foreach ((array) ($datos['votos'] ?? []) as $opcionId => $votos) {
                $clave = (int) $opcionId;

                if (! isset($votosPorOpcion[$clave])) {
                    continue;
                }

                $votosPorOpcion[$clave] += (int) $votos;
            }

            $noRegistradas += (int) ($datos['no_registradas'] ?? 0);
            $nulos += (int) ($datos['nulos'] ?? 0);
            $total += array_sum(array_map('intval', (array) ($datos['votos'] ?? [])))
                + (int) ($datos['no_registradas'] ?? 0)
                + (int) ($datos['nulos'] ?? 0);
        }

        return [
            'opciones' => $votosPorOpcion,
            'no_registradas' => $noRegistradas,
            'nulos' => $nulos,
            'total' => $total,
        ];
    }
}
