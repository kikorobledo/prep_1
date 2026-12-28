<?php

namespace App\Modules\Validacion\Services;

use App\Modules\Actas\Exceptions\TransicionInvalidaException;
use App\Modules\Actas\Models\Acta;
use App\Modules\Actas\Services\ActaStateMachine;
use App\Modules\Auditoria\Services\CustodiaService;
use App\Modules\Auditoria\Services\RegistroAuditoriaService;
use App\Modules\Captura\Models\Captura;
use App\Modules\Captura\Models\Comparacion;
use App\Modules\Identidad\Models\Usuario;
use App\Modules\Validacion\Exceptions\ValidacionNoPermitidaException;
use App\Modules\Validacion\Models\Validacion;
use Illuminate\Support\Facades\DB;

/**
 * Contabilización y validación (PTO, plan §2.2, CP-08).
 *
 * Contabilización automática (acta verificada con capturas coincidentes):
 *  - "Excede lista nominal": la suma de votos asentados excede la lista
 *    nominal de la casilla → el acta NO se contabiliza, pero se captura y
 *    publica igual; se registra en Observaciones.
 *  - "Todos ilegibles y/o sin dato": sin ninguna cantidad legible → idem.
 *  - Resto de actas verificadas: contabilizadas (CONTABILIZADA=1).
 *
 * Validación de discrepancias: el validador tipifica y decide tras el cotejo
 * con el acta/imagen. Contabilizar un acta que llegó a validación por
 * discrepancia requiere autorización excepcional de la Coordinación de
 * Validación (plan §2.1). La validación NUNCA altera el contenido del acta
 * (capturas): solo contabilización, motivo y estado.
 *
 * Simplificación documentada: "todos ilegibles" se aproxima a captura con
 * todos los campos en cero; la detección de ilegibilidad por letra requiere
 * el flujo de captura con letra/número (Fase 3+) y OCR.
 */
class ContabilizacionService
{
    public const TIPIFICACIONES = [
        'excede_lista_nominal',
        'todos_ilegibles_sin_dato',
        'divergencia_letra_numero',
        'fuera_catalogo',
        'otra',
    ];

    public const DECISIONES = ['contabilizada', 'no_contabilizada'];

    private const MOTIVO_POR_TIPIFICACION = [
        'excede_lista_nominal' => 'excede_lista_nominal',
        'todos_ilegibles_sin_dato' => 'todos_ilegibles_sin_dato',
    ];

    public function __construct(
        private readonly ActaStateMachine $machine,
        private readonly CustodiaService $custodia,
        private readonly RegistroAuditoriaService $auditoria,
    ) {}

    /**
     * Contabilización automática de un acta verificada.
     *
     * @throws TransicionInvalidaException
     */
    public function evaluarAutomatica(Acta $acta, ?Usuario $actor = null): Acta
    {
        if ($acta->estado !== Acta::ESTADO_VERIFICADA) {
            return $acta; // idempotente: solo aplica sobre actas verificadas
        }

        $captura = Captura::query()
            ->where('acta_id', $acta->id)
            ->orderByDesc('intento')
            ->first();

        if ($captura === null) {
            return $acta;
        }

        $total = $this->totalCaptura($captura);
        $listaNominal = $acta->casilla?->lista_nominal;

        [$contabilizada, $motivo, $marca] = $this->evaluarReglas($total, $listaNominal);

        return DB::transaction(function () use ($acta, $contabilizada, $motivo, $marca, $actor, $total): Acta {
            $acta->contabilizada = $contabilizada;
            $acta->motivo_no_contabilizacion = $motivo;

            if ($marca !== null) {
                $acta->observaciones = trim(($acta->observaciones ? $acta->observaciones.' · ' : '').$marca);
            }

            $acta->save();

            $this->machine->transicionar(
                $acta,
                $contabilizada ? Acta::ESTADO_CONTABILIZADA : Acta::ESTADO_NO_CONTABILIZADA,
                $actor,
                ['motivo' => $marca ?? 'contabilizacion_automatica', 'total_calculado' => $total],
            );

            $this->auditoria->registrar(
                accion: 'acta.contabilizacion_automatica',
                esquemaTabla: 'oltp_actas',
                registroId: $acta->id,
                datosDespues: [
                    'contabilizada' => $contabilizada,
                    'motivo_no_contabilizacion' => $motivo,
                    'total_calculado' => $total,
                ],
                usuario: $actor,
            );

            return $acta->refresh();
        });
    }

    /**
     * Resuelve un acta en validación tras el cotejo con el acta/imagen.
     *
     * @throws ValidacionNoPermitidaException
     */
    public function resolver(
        Acta $acta,
        Usuario $validador,
        string $tipificacion,
        string $decision,
        ?string $resolucion = null,
        ?Usuario $coordinador = null,
    ): Validacion {
        if ($acta->estado !== Acta::ESTADO_EN_VALIDACION) {
            throw ValidacionNoPermitidaException::actaNoEnValidacion($acta->clave_acta, $acta->estado);
        }

        if (! in_array($decision, self::DECISIONES, true)) {
            throw ValidacionNoPermitidaException::decisionInvalida($decision);
        }

        if (! in_array($tipificacion, self::TIPIFICACIONES, true)) {
            throw ValidacionNoPermitidaException::tipificacionInvalida($tipificacion);
        }

        // Autorización excepcional: contabilizar tras discrepancia requiere
        // coordinación (plan §2.1; separación de funciones RD-005/RD-068).
        $requiereCoordinador = $decision === 'contabilizada' && $this->tieneDiscrepancia($acta);
        $coordinadorId = null;

        if ($requiereCoordinador) {
            if ($coordinador === null || ! $coordinador->activo) {
                throw ValidacionNoPermitidaException::requiereCoordinador($acta->clave_acta);
            }

            if (! $coordinador->tienePermiso('validacion.autorizar')) {
                throw ValidacionNoPermitidaException::coordinadorSinPermiso();
            }

            $coordinadorId = $coordinador->id;
        }

        $validacion = DB::transaction(function () use ($acta, $validador, $tipificacion, $decision, $resolucion, $coordinadorId): Validacion {
            $registro = Validacion::query()->create([
                'acta_id' => $acta->id,
                'validador_id' => $validador->id,
                'coordinador_autorizacion_id' => $coordinadorId,
                'tipificacion' => $tipificacion,
                'decision' => $decision,
                'resolucion' => $resolucion,
                'fecha_hora' => now(),
            ]);

            $acta->contabilizada = $decision === 'contabilizada';
            $acta->motivo_no_contabilizacion = $decision === 'no_contabilizada'
                ? (self::MOTIVO_POR_TIPIFICACION[$tipificacion] ?? 'otro')
                : null;

            // CP-08: la validación NO altera el contenido del acta (capturas);
            // solo contabilización, motivo tipificado y estado.
            $acta->save();

            $this->machine->transicionar(
                $acta,
                $registro->decision === 'contabilizada'
                    ? Acta::ESTADO_CONTABILIZADA
                    : Acta::ESTADO_NO_CONTABILIZADA,
                $validador,
                ['motivo' => 'validacion', 'validacion_id' => $registro->id, 'tipificacion' => $tipificacion],
            );

            $this->custodia->registrar(
                evento: 'validacion',
                actaId: $acta->id,
                actor: $validador,
                detalle: [
                    'validacion_id' => $registro->id,
                    'tipificacion' => $tipificacion,
                    'decision' => $decision,
                ],
            );

            if ($coordinadorId !== null) {
                $this->custodia->registrar(
                    evento: 'autorizacion_coordinador',
                    actaId: $acta->id,
                    actor: $validador,
                    detalle: ['coordinador_id' => $coordinadorId, 'validacion_id' => $registro->id],
                );
            }

            $this->auditoria->registrar(
                accion: 'acta.validacion',
                esquemaTabla: 'oltp_validaciones',
                registroId: $registro->id,
                datosDespues: ['tipificacion' => $tipificacion, 'decision' => $decision],
                usuario: $validador,
            );

            return $registro;
        });

        return $validacion;
    }

    /**
     * ¿El acta llegó a validación por discrepancia de capturas?
     */
    public function tieneDiscrepancia(Acta $acta): bool
    {
        return Comparacion::query()
            ->where('acta_id', $acta->id)
            ->where('resultado', 'diferentes')
            ->exists();
    }

    /**
     * @return array{0: bool, 1: string|null, 2: string|null} [contabilizada, motivo, marca observaciones]
     */
    private function evaluarReglas(int $total, ?int $listaNominal): array
    {
        // Regla PTO: "Excede lista nominal" — la suma de votos asentados excede
        // la lista nominal de la casilla (simplificación sin representantes
        // adicionales; el máximo de representantes se ratifica con DEOE).
        if ($listaNominal !== null && $total > $listaNominal) {
            return [false, 'excede_lista_nominal', 'Excede lista nominal'];
        }

        // Regla PTO: "Todos ilegibles y/o sin dato" — sin ninguna cantidad
        // legible (aproximación: todos los campos numéricos en cero).
        if ($total === 0) {
            return [false, 'todos_ilegibles_sin_dato', 'Todos ilegibles y/o sin dato'];
        }

        return [true, null, null];
    }

    private function totalCaptura(Captura $captura): int
    {
        $datos = $captura->datos ?? [];

        return array_sum(array_map('intval', (array) ($datos['votos'] ?? [])))
            + (int) ($datos['no_registradas'] ?? 0)
            + (int) ($datos['nulos'] ?? 0);
    }
}
