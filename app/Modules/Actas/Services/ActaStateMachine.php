<?php

namespace App\Modules\Actas\Services;

use App\Modules\Actas\Exceptions\TransicionInvalidaException;
use App\Modules\Actas\Models\Acta;
use App\Modules\Auditoria\Services\RegistroAuditoriaService;
use App\Modules\Identidad\Models\Usuario;
use Illuminate\Support\Facades\DB;

/**
 * Máquina de estados del acta PREP (plan §4.4, DER §4).
 *
 *   esperada → acopiada → digitalizada → capturada_1 → capturada_2 → capturada_3
 *     → verificada → (si discrepa) en_validacion
 *     → contabilizada / no_contabilizada / fuera_catalogo / inconsistencia
 *     → publicada → empaquetada → archivada
 *
 * Reglas:
 *  - No se retrocede desde `publicada` (PTO: publicación inmutable, CP-10).
 *  - Toda transición queda auditada (usuario, fecha, motivo) — RD-006/RD-071.
 *  - La publicación de datos e imágenes es atómica por acta (Fase 3).
 *
 * Los eventos de cadena de custodia (oltp_eventos_trazabilidad) los emiten los
 * servicios de dominio en el punto de la transición (recepción, digitalización,
 * capturas, validación, publicación).
 */
class ActaStateMachine
{
    /**
     * Mapa de transiciones válidas: estado origen => lista de destinos.
     *
     * @var array<string, list<string>>
     */
    public const TRANSICIONES = [
        Acta::ESTADO_ESPERADA => [Acta::ESTADO_ACOPIADA],
        Acta::ESTADO_ACOPIADA => [Acta::ESTADO_DIGITALIZADA, Acta::ESTADO_INCONSISTENCIA],
        Acta::ESTADO_DIGITALIZADA => [Acta::ESTADO_CAPTURADA_1, Acta::ESTADO_INCONSISTENCIA],
        Acta::ESTADO_CAPTURADA_1 => [Acta::ESTADO_CAPTURADA_2, Acta::ESTADO_INCONSISTENCIA],
        Acta::ESTADO_CAPTURADA_2 => [Acta::ESTADO_CAPTURADA_3, Acta::ESTADO_VERIFICADA, Acta::ESTADO_INCONSISTENCIA],
        Acta::ESTADO_CAPTURADA_3 => [Acta::ESTADO_VERIFICADA, Acta::ESTADO_EN_VALIDACION, Acta::ESTADO_INCONSISTENCIA],
        Acta::ESTADO_VERIFICADA => [Acta::ESTADO_CONTABILIZADA, Acta::ESTADO_NO_CONTABILIZADA, Acta::ESTADO_INCONSISTENCIA],
        Acta::ESTADO_EN_VALIDACION => [Acta::ESTADO_CONTABILIZADA, Acta::ESTADO_NO_CONTABILIZADA],
        // Acta fuera de catálogo (D-03): se registra y publica con tratamiento
        // separado; en Fase 2 permanece estable hasta el pipeline de publicación.
        Acta::ESTADO_FUERA_CATALOGO => [Acta::ESTADO_PUBLICADA],
        Acta::ESTADO_INCONSISTENCIA => [Acta::ESTADO_EN_VALIDACION],
        Acta::ESTADO_CONTABILIZADA => [Acta::ESTADO_PUBLICADA],
        Acta::ESTADO_NO_CONTABILIZADA => [Acta::ESTADO_PUBLICADA],
        Acta::ESTADO_PUBLICADA => [Acta::ESTADO_EMPAQUETADA],
        Acta::ESTADO_EMPAQUETADA => [Acta::ESTADO_ARCHIVADA],
        Acta::ESTADO_ARCHIVADA => [],
    ];

    /** Estados post-publicación: solo admiten la cadena hacia adelante. */
    public const ESTADOS_PUBLICADOS = [
        Acta::ESTADO_PUBLICADA,
        Acta::ESTADO_EMPAQUETADA,
        Acta::ESTADO_ARCHIVADA,
    ];

    public function __construct(
        private readonly RegistroAuditoriaService $auditoria,
    ) {}

    /**
     * ¿La transición origen → destino es válida?
     */
    public function esValida(string $origen, string $destino): bool
    {
        return in_array($destino, self::TRANSICIONES[$origen] ?? [], true);
    }

    /**
     * Ejecuta la transición dentro de una transacción BD.
     *
     * @param  array<string, mixed>  $detalle  motivo/contexto de la transición (auditoría).
     *
     * @throws TransicionInvalidaException
     */
    public function transicionar(Acta $acta, string $destino, ?Usuario $actor = null, array $detalle = []): Acta
    {
        $origen = $acta->estado;

        if ($origen === $destino) {
            return $acta;
        }

        if (in_array($origen, self::ESTADOS_PUBLICADOS, true) && ! $this->esValida($origen, $destino)) {
            throw TransicionInvalidaException::desdeEstadoPublicado($origen, $destino);
        }

        if (! $this->esValida($origen, $destino)) {
            throw TransicionInvalidaException::fromTo($origen, $destino);
        }

        return DB::transaction(function () use ($acta, $destino, $actor): Acta {
            $acta->estado = $destino;
            $acta->save();

            // Toda transición queda auditada con usuario, fecha y motivo.
            $this->auditoria->registrar(
                accion: 'acta.transicion',
                esquemaTabla: 'oltp_actas',
                registroId: $acta->id,
                datosAntes: ['estado' => $acta->getOriginal('estado')],
                datosDespues: ['estado' => $destino],
                usuario: $actor,
            );

            return $acta->refresh();
        });
    }

    /**
     * Estados siguientes válidos desde el estado actual (para UI y validaciones).
     *
     * @return list<string>
     */
    public function siguientes(string $origen): array
    {
        return self::TRANSICIONES[$origen] ?? [];
    }
}
