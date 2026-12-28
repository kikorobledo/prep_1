<?php

namespace App\Modules\Captura\Services;

use App\Modules\Actas\Models\Acta;
use App\Modules\Actas\Services\ActaStateMachine;
use App\Modules\Auditoria\Services\CustodiaService;
use App\Modules\Captura\Models\Captura;
use App\Modules\Captura\Models\Comparacion;
use App\Modules\Identidad\Models\Usuario;
use App\Modules\Validacion\Services\ContabilizacionService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Comparación automática de capturas (PTO, CP-09).
 *
 * Regla: 1ª vs 2ª → si coinciden, concluye (verificada); si no, 3ª captura
 * (ciega); 2ª vs 3ª → si coinciden, concluye; si no, pasa a Validación.
 *
 * Contrato de datos de captura (oltp_capturas.datos, JSON):
 *   {
 *     "votos": {"<opcion_id>": <entero ≥ 0>, …},
 *     "no_registradas": <entero ≥ 0>,
 *     "nulos": <entero ≥ 0>
 *   }
 *
 * TOTAL_VOTOS_CALCULADO = suma(votos) + no_registradas + nulos (base de los
 * agregados del portal; NO se usa TOTAL_VOTOS_ASENTADO — plan §2.2).
 */
class ComparacionService
{
    public const RESULTADO_CONCLUIDA = 'concluida';

    public const RESULTADO_REQUIERE_TERERA = 'requiere_tercera';

    public const RESULTADO_PASA_VALIDACION = 'pasa_validacion';

    public function __construct(
        private readonly ActaStateMachine $machine,
        private readonly CustodiaService $custodia,
        private readonly ContabilizacionService $contabilizacion,
    ) {}

    /**
     * Compara las dos últimas capturas del acta y aplica el resultado al
     * ciclo de vida. Debe ejecutarse después de registrar una captura.
     *
     * @return array{resultado: string, comparacion: Comparacion|null, acta: Acta}
     *
     * @throws RuntimeException si faltan capturas por comparar.
     */
    public function comparar(Acta $acta, ?Usuario $actor = null): array
    {
        $capturas = Captura::query()
            ->where('acta_id', $acta->id)
            ->orderByDesc('intento')
            ->limit(2)
            ->get();

        if ($capturas->count() < 2) {
            throw new RuntimeException(sprintf(
                'El acta %s tiene %d captura(s); se requieren 2 para comparar.',
                $acta->clave_acta,
                $capturas->count(),
            ));
        }

        /** @var Captura $capturaB */
        $capturaB = $capturas[0]; // intento más reciente
        /** @var Captura $capturaA */
        $capturaA = $capturas[1];

        $diferencias = $this->diferenciasEntre($capturaA, $capturaB);
        $iguales = $diferencias === [];

        $comparacion = DB::transaction(function () use ($acta, $capturaA, $capturaB, $diferencias, $iguales): Comparacion {
            return Comparacion::query()->create([
                'acta_id' => $acta->id,
                'captura_a_id' => $capturaA->id,
                'captura_b_id' => $capturaB->id,
                'resultado' => $iguales ? 'iguales' : 'diferentes',
                'detalles' => [
                    'diferencias' => $diferencias,
                    'total_calculado_a' => $this->totalCalculado($capturaA),
                    'total_calculado_b' => $this->totalCalculado($capturaB),
                ],
                'fecha_hora' => now(),
            ]);
        });

        // Cadena de custodia: verificación automática de la comparación.
        $this->custodia->registrar(
            evento: 'verificacion_automatica',
            actaId: $acta->id,
            actor: $actor,
            detalle: [
                'comparacion_id' => $comparacion->id,
                'resultado' => $comparacion->resultado,
                'capturas' => [$capturaA->intento, $capturaB->intento],
                'diferencias' => count($diferencias),
            ],
        );

        if ($iguales) {
            // Concluye: captura y verificación automática coinciden.
            $this->machine->transicionar($acta, Acta::ESTADO_VERIFICADA, $actor, [
                'motivo' => 'comparacion_iguales',
                'comparacion_id' => $comparacion->id,
            ]);

            $this->contabilizacion->evaluarAutomatica($acta, $actor);

            return ['resultado' => self::RESULTADO_CONCLUIDA, 'comparacion' => $comparacion, 'acta' => $acta->refresh()];
        }

        // Diferentes: si ya fue el tercer intento, pasa a Validación.
        if ($capturaB->intento >= 3) {
            $this->machine->transicionar($acta, Acta::ESTADO_EN_VALIDACION, $actor, [
                'motivo' => 'discrepancia_capturas',
                'comparacion_id' => $comparacion->id,
            ]);

            return ['resultado' => self::RESULTADO_PASA_VALIDACION, 'comparacion' => $comparacion, 'acta' => $acta->refresh()];
        }

        // Discrepancia entre 1ª y 2ª: procede la tercera captura (ciega).
        return ['resultado' => self::RESULTADO_REQUIERE_TERERA, 'comparacion' => $comparacion, 'acta' => $acta->refresh()];
    }

    /**
     * Diferencias campo a campo entre dos capturas (vacío = idénticas).
     *
     * @return list<array{campo: string, captura_a: mixed, captura_b: mixed}>
     */
    public function diferenciasEntre(Captura $a, Captura $b): array
    {
        $diferencias = [];

        $votosA = $this->normalizarVotos($a);
        $votosB = $this->normalizarVotos($b);

        $claves = array_unique(array_merge(array_keys($votosA), array_keys($votosB)));
        sort($claves);

        foreach ($claves as $clave) {
            $va = $votosA[$clave] ?? 0;
            $vb = $votosB[$clave] ?? 0;

            if ($va !== $vb) {
                $diferencias[] = ['campo' => (string) $clave, 'captura_a' => $va, 'captura_b' => $vb];
            }
        }

        return $diferencias;
    }

    /**
     * TOTAL_VOTOS_CALCULADO de una captura: suma de todos los campos numéricos.
     */
    public function totalCalculado(Captura $captura): int
    {
        $datos = $captura->datos ?? [];

        $total = array_sum(array_map('intval', (array) ($datos['votos'] ?? [])));
        $total += (int) ($datos['no_registradas'] ?? 0);
        $total += (int) ($datos['nulos'] ?? 0);

        return $total;
    }

    /**
     * Votos normalizados: claves de opción como string → entero.
     *
     * @return array<string, int>
     */
    private function normalizarVotos(Captura $captura): array
    {
        $votos = (array) (($captura->datos ?? [])['votos'] ?? []);

        $normalizados = [];

        foreach ($votos as $opcionId => $cantidad) {
            $normalizados[(string) $opcionId] = (int) $cantidad;
        }

        ksort($normalizados);

        return $normalizados;
    }
}
