<?php

namespace App\Modules\Publicacion\Services;

use App\Modules\Actas\Models\Acta;
use App\Modules\Actas\Services\ActaStateMachine;
use App\Modules\Auditoria\Models\Auditoria;
use App\Modules\Auditoria\Services\CustodiaService;
use App\Modules\Auditoria\Services\RegistroAuditoriaService;
use App\Modules\Catalogos\Models\ActaEsperada;
use App\Modules\Catalogos\Models\Casilla;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Identidad\Models\Usuario;
use App\Modules\Publicacion\Models\ArchivoPublicado;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Publicacion\Models\ResumenCorte;
use App\Modules\Publicacion\Support\Porcentajes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Orquestador del pipeline de publicación (Fase 3, Gate 3).
 *
 * Un corte ejecuta, en una sola transacción:
 *  1. Snapshot inmutable de cada acta candidata (pub_actas_publicadas) +
 *     transición a `publicada` + evento de custodia `publicacion`.
 *  2. Agregados por nivel (AgregacionService) con regla CONTABILIZADA=1.
 *  3. Resumen del corte (pub_resumenes_corte).
 *  4. Exportación Formato 18.5 (CSV/LEEME/ZIP) con hashes SHA-256.
 *  5. corte->estado = `publicado` + hash de paquete.
 *
 * Si algo falla, la transacción revierte y el corte NO existe (el corte se
 * crea dentro de la misma transacción; no quedan cortes huérfanos `generando`
 * por errores de aplicación — sólo por caídas del proceso, que un corte
 * posterior sustituye con nuevo número).
 */
class PublicacionService
{
    /** Estados del acta que implican al menos una captura registrada. */
    public const ESTADOS_CAPTURADAS = [
        Acta::ESTADO_CAPTURADA_1,
        Acta::ESTADO_CAPTURADA_2,
        Acta::ESTADO_CAPTURADA_3,
        Acta::ESTADO_VERIFICADA,
        Acta::ESTADO_EN_VALIDACION,
        Acta::ESTADO_CONTABILIZADA,
        Acta::ESTADO_NO_CONTABILIZADA,
        Acta::ESTADO_PUBLICADA,
        Acta::ESTADO_EMPAQUETADA,
        Acta::ESTADO_ARCHIVADA,
    ];

    public function __construct(
        private readonly SnapshotService $snapshots,
        private readonly AgregacionService $agregacion,
        private readonly Exportacion185Service $exportacion,
        private readonly ActaStateMachine $machine,
        private readonly CustodiaService $custodia,
        private readonly RegistroAuditoriaService $auditoria,
    ) {}

    /**
     * Ejecuta un corte de publicación para una elección.
     */
    public function ejecutarCorte(Eleccion $eleccion, ?Usuario $actor = null): CortePublicacion
    {
        $this->exigirPublicacionAbierta($eleccion);

        return DB::transaction(function () use ($eleccion, $actor): CortePublicacion {
            $corte = CortePublicacion::query()->create([
                'election_id' => $eleccion->id,
                'numero_corte' => $this->siguienteNumero($eleccion),
                'etiqueta' => $this->siguienteEtiqueta($eleccion),
                'fecha_hora' => now(),
                'estado' => CortePublicacion::ESTADO_GENERANDO,
            ]);

            // 1. Snapshots + transición + custodia, acta por acta.
            $candidatas = Acta::porPublicar()
                ->where('election_id', $eleccion->id)
                ->with(['casilla', 'capturas'])
                ->get();

            foreach ($candidatas as $acta) {
                $this->snapshots->publicar($corte, $acta);

                $this->machine->transicionar(
                    $acta,
                    Acta::ESTADO_PUBLICADA,
                    $actor,
                    ['motivo' => 'publicacion_corte', 'corte_id' => $corte->id, 'etiqueta' => $corte->etiqueta],
                );

                $acta->forceFill(['fecha_publicacion' => now()])->save();

                $this->custodia->registrar(
                    'publicacion',
                    $acta->id,
                    null,
                    $actor,
                    ['corte_id' => $corte->id, 'etiqueta' => $corte->etiqueta],
                );
            }

            // 2. Agregados por nivel.
            $this->agregacion->agregar($corte);

            // 3. Resumen del corte.
            $this->calcularResumen($corte);

            // 4. Exportación 18.5 (archivos + hashes).
            $archivos = $this->exportacion->exportar($corte);
            $zip = collect($archivos)->firstWhere('tipo', 'zip');

            // 5. Publicación del corte.
            $corte->forceFill([
                'hash_paquete' => $zip?->hash_sha256,
                'estado' => CortePublicacion::ESTADO_PUBLICADO,
            ])->save();

            $this->auditoria->registrar(
                'publicacion.corte',
                'pub_cortes_publicacion',
                $corte->id,
                null,
                [
                    'eleccion' => $eleccion->clave,
                    'etiqueta' => $corte->etiqueta,
                    'actas_publicadas' => $candidatas->count(),
                    'hash_paquete' => $zip?->hash_sha256,
                ],
                $actor,
            );

            return $corte->fresh();
        });
    }

    /**
     * Cierre formal de la publicación de una elección (Fase 8).
     *
     * - El corte final debe estar `publicado`;
     * - verifica los objetos del paquete (SHA-256, RD-070);
     * - marca `cerrado` los cortes `publicado` anteriores (historial de
     *   versiones); el corte final queda `publicado` (portal/API lo siguen
     *   sirviendo como resultado definitivo);
     * - registra `publicacion.cierre` en auditoría (append-only, RD-006).
     *
     * Tras el cierre, ejecutarCorte() rechaza cortes nuevos para la elección
     * (guard `exigirPublicacionAbierta`, consulta la auditoría). Reabrir
     * exige acuerdo del Consejo General y queda fuera del sistema.
     *
     * @return array{eleccion: string, corte_final: int, etiqueta: string, cortes_cerrados: list<int>, archivos_verificados: int}
     */
    public function cerrarPublicacion(Eleccion $eleccion, ?Usuario $actor = null): array
    {
        return DB::transaction(function () use ($eleccion, $actor): array {
            $final = CortePublicacion::query()
                ->where('election_id', $eleccion->id)
                ->where('estado', CortePublicacion::ESTADO_PUBLICADO)
                ->orderByDesc('numero_corte')
                ->first();

            if ($final === null) {
                throw new RuntimeException("La elección {$eleccion->clave} no tiene cortes publicados que cerrar.");
            }

            // Integridad del paquete final al cierre (RD-070).
            $archivos = ArchivoPublicado::query()->where('corte_id', $final->id)->get();
            $disco = Storage::disk((string) config('prep.publicacion.disk', 'private'));

            foreach ($archivos as $archivo) {
                if (! $disco->exists($archivo->ruta)) {
                    throw new RuntimeException("Objeto del paquete ausente al cierre: {$archivo->ruta}");
                }

                $contenido = $disco->get($archivo->ruta);

                if ($contenido === null || hash('sha256', $contenido) !== $archivo->hash_sha256) {
                    throw new RuntimeException("Hash inconsistente al cierre: {$archivo->ruta}");
                }
            }

            $cerrados = [];

            foreach (CortePublicacion::query()
                ->where('election_id', $eleccion->id)
                ->where('estado', CortePublicacion::ESTADO_PUBLICADO)
                ->where('id', '!=', $final->id)
                ->pluck('id') as $id) {
                $cerrados[] = (int) $id;
            }

            if ($cerrados !== []) {
                CortePublicacion::query()
                    ->where('election_id', $eleccion->id)
                    ->whereIn('id', $cerrados)
                    ->update(['estado' => CortePublicacion::ESTADO_CERRADO]);
            }

            $this->auditoria->registrar(
                'publicacion.cierre',
                'pub_cortes_publicacion',
                $final->id,
                null,
                [
                    'eleccion' => $eleccion->clave,
                    'corte_final' => $final->id,
                    'etiqueta' => $final->etiqueta,
                    'cortes_cerrados' => $cerrados,
                    'archivos_verificados' => $archivos->count(),
                ],
                $actor,
            );

            return [
                'eleccion' => $eleccion->clave,
                'corte_final' => $final->id,
                'etiqueta' => $final->etiqueta,
                'cortes_cerrados' => $cerrados,
                'archivos_verificados' => $archivos->count(),
            ];
        });
    }

    /**
     * ¿La publicación de la elección está formalmente cerrada? (Fase 8).
     */
    public function estaCerrada(Eleccion $eleccion): bool
    {
        return Auditoria::query()
            ->where('accion', 'publicacion.cierre')
            ->where('datos_despues->eleccion', $eleccion->clave)
            ->exists();
    }

    /**
     * Guard tras el cierre formal (Fase 8): no se generan cortes nuevos si
     * existe `publicacion.cierre` registrado para la elección (auditoría,
     * RD-006). La reapertura exige acuerdo del Consejo General y queda fuera
     * del sistema (RUNBOOK §3.3).
     */
    private function exigirPublicacionAbierta(Eleccion $eleccion): void
    {
        if ($this->estaCerrada($eleccion)) {
            throw new RuntimeException(
                "Publicación de {$eleccion->clave} formalmente CERRADA: no se generan cortes nuevos (Fase 8). "
                .'La reapertura requiere acuerdo del Consejo General y registro fuera del sistema.',
            );
        }
    }

    /**
     * Persiste (o recrea) el resumen del corte.
     */
    public function calcularResumen(CortePublicacion $corte): ResumenCorte
    {
        $indicadores = $this->calcularIndicadores($corte->eleccion);

        return ResumenCorte::query()->updateOrCreate(
            ['corte_id' => $corte->id],
            $indicadores,
        );
    }

    /**
     * Indicadores del resumen para una elección, recalculados desde oltp.
     *
     * Lógica compartida con la conciliación (ConciliacionService): el resumen
     * persistido debe coincidir con un recálculo en cualquier momento.
     *
     * Supuestos documentados (docs/DESVIACIONES_MYSQL.md):
     *  - registradas = actas recibidas (fecha_acopio != NULL), excluye fuera
     *    de catálogo.
     *  - porcentajes de capturadas/contabilizadas sobre registradas.
     *  - C_CS = votos de contabilizadas incluyendo casillas especiales;
     *    S_CS = excluyendo especiales (ABIERTO-02, provisional).
     *  - participación = C_CS / lista nominal de actas contabilizadas.
     *
     * @return array<string, int|float>
     */
    public function calcularIndicadores(Eleccion $eleccion): array
    {
        $actas = Acta::query()
            ->where('election_id', $eleccion->id)
            ->with(['casilla', 'capturas' => fn ($q) => $q->orderByDesc('intento')->limit(1)])
            ->get();

        $esperadas = ActaEsperada::query()->where('election_id', $eleccion->id)->count();

        $fueraCatalogo = $actas->filter->esFueraDeCatalogo();
        $registradas = $actas->filter(
            fn (Acta $a): bool => ! $a->esFueraDeCatalogo() && $a->fecha_acopio !== null,
        );
        $capturadas = $registradas->filter(fn (Acta $a): bool => in_array($a->estado, self::ESTADOS_CAPTURADAS, true));
        $contabilizadas = $registradas->filter(fn (Acta $a): bool => $a->contabilizada === true);
        $noContabilizadas = $registradas->filter(fn (Acta $a): bool => $a->contabilizada === false);

        [$votosMr, $votosRp, $votosCCS, $votosSCS, $listaNominal] = $this->sumasVotos($contabilizadas);

        return [
            'actas_esperadas' => $esperadas,
            'actas_registradas' => $registradas->count(),
            'actas_fuera_catalogo' => $fueraCatalogo->count(),
            'actas_capturadas' => $capturadas->count(),
            'porcentaje_capturadas' => Porcentajes::porcentajeTruncado($capturadas->count(), $registradas->count()),
            'actas_contabilizadas' => $contabilizadas->count(),
            'porcentaje_contabilizadas' => Porcentajes::porcentajeTruncado($contabilizadas->count(), $registradas->count()),
            'actas_no_contabilizadas' => $noContabilizadas->count(),
            'lista_nominal_actas_contabilizadas' => $listaNominal,
            'total_votos_mr' => $votosMr,
            'total_votos_rp' => $votosRp,
            'total_votos_c_cs' => $votosCCS,
            'total_votos_s_cs' => $votosSCS,
            'porcentaje_participacion' => Porcentajes::porcentajeTruncado($votosCCS, $listaNominal),
        ];
    }

    /**
     * Sumas de votos de un conjunto de actas contabilizadas.
     *
     * La lista nominal se cuenta UNA VEZ por casilla (una casilla especial de
     * diputaciones tiene acta MR y acta RP sobre la misma lista nominal).
     *
     * @param  Collection<int, Acta>  $actas
     * @return array{0: int, 1: int, 2: int, 3: int, 4: int} mr, rp, c_cs, s_cs, lista_nominal
     */
    private function sumasVotos(Collection $actas): array
    {
        $mr = 0;
        $rp = 0;
        $cCs = 0;
        $sCs = 0;
        $listaNominal = 0;
        $casillasContadas = [];

        foreach ($actas as $acta) {
            $captura = $acta->capturas->first();
            $datos = $captura !== null ? $captura->datos : [];
            $total = array_sum(array_map('intval', (array) ($datos['votos'] ?? [])))
                + (int) ($datos['no_registradas'] ?? 0)
                + (int) ($datos['nulos'] ?? 0);

            $casilla = $acta->casilla;
            $esEspecial = $casilla?->tipo_casilla === Casilla::TIPO_ESPECIAL;

            if ($acta->tipo_acta === Acta::TIPO_MR) {
                $mr += $total;
            } elseif ($acta->tipo_acta === Acta::TIPO_RP) {
                $rp += $total;
            }

            $cCs += $total;

            if (! $esEspecial) {
                $sCs += $total;
            }

            if ($casilla !== null && ! isset($casillasContadas[$casilla->id])) {
                $casillasContadas[$casilla->id] = true;
                $listaNominal += $casilla->lista_nominal;
            }
        }

        return [$mr, $rp, $cCs, $sCs, $listaNominal];
    }

    private function siguienteNumero(Eleccion $eleccion): int
    {
        return (int) CortePublicacion::query()
            ->where('election_id', $eleccion->id)
            ->max('numero_corte') + 1;
    }

    /**
     * Etiqueta del corte: nomenclatura oficial 18.5 (Ymd_Hi). En jornada los
     * cortes se separan ≥20 min (scheduler), por lo que la colisión es
     * excepcional; si ocurre (reintento manual en el mismo minuto) se añade
     * sufijo -2, -3… para respetar el índice único por elección.
     */
    private function siguienteEtiqueta(Eleccion $eleccion): string
    {
        $base = now()->format('Ymd_Hi');

        $existe = static function (string $etiqueta) use ($eleccion): bool {
            return CortePublicacion::query()
                ->where('election_id', $eleccion->id)
                ->where('etiqueta', $etiqueta)
                ->exists();
        };

        if (! $existe($base)) {
            return $base;
        }

        for ($sufijo = 2; $sufijo <= 99; $sufijo++) {
            $candidata = $base.'-'.$sufijo;

            if (! $existe($candidata)) {
                return $candidata;
            }
        }

        throw new RuntimeException('No se pudo generar una etiqueta de corte única para la elección '.$eleccion->clave.'.');
    }
}
