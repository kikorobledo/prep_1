<?php

namespace App\Modules\Captura\Services;

use App\Modules\Actas\Models\Acta;
use App\Modules\Captura\Exceptions\CapturaNoPermitidaException;
use App\Modules\Captura\Models\Captura;
use App\Modules\Identidad\Models\Usuario;
use Illuminate\Database\Eloquent\Collection;

/**
 * Motor de asignación de la captura redundante (PTO, CP-09).
 *
 * Reglas:
 *  - Intentos 1, 2 y 3; los intentos 2 y 3 son SIEMPRE ciegas (no muestran
 *    capturas previas ni repiten capturista).
 *  - Un capturista no puede registrar dos capturas de la misma acta.
 *  - El estado del acta determina el intento que procede:
 *    digitalizada → 1 · capturada_1 → 2 · capturada_2 → 3.
 *
 * La asignación es por elegibilidad (cola first-come); el balanceo de carga
 * entre capturistas queda para iteraciones posteriores. El trigger de BD
 * `oltp_capturas_reglas_*` refuerza ceguedad y no-repetición como última línea.
 */
class AsignacionService
{
    /** Estado del acta => intento de captura que procede. */
    public const INTENTO_POR_ESTADO = [
        Acta::ESTADO_DIGITALIZADA => 1,
        Acta::ESTADO_CAPTURADA_1 => 2,
        Acta::ESTADO_CAPTURADA_2 => 3,
    ];

    /**
     * Próximo intento de captura que procede para el acta (1..3).
     *
     * @throws CapturaNoPermitidaException si el acta no admite capturas.
     */
    public function proximoIntento(Acta $acta): int
    {
        $intentos = Captura::query()->where('acta_id', $acta->id)->count();

        if ($intentos >= 3) {
            throw CapturaNoPermitidaException::intentosAgotados($acta->clave_acta);
        }

        // El estado manda; el conteo de capturas valida coherencia.
        $intentoPorEstado = self::INTENTO_POR_ESTADO[$acta->estado] ?? null;

        if ($intentoPorEstado === null) {
            throw CapturaNoPermitidaException::sinCapturasPendientes($acta);
        }

        if ($intentos + 1 !== $intentoPorEstado) {
            throw CapturaNoPermitidaException::estadoRequiereOtroIntento(
                $acta->clave_acta,
                $acta->estado,
                $intentoPorEstado,
            );
        }

        return $intentoPorEstado;
    }

    /**
     * ¿Puede este usuario registrar el próximo intento del acta?
     *
     * @throws CapturaNoPermitidaException con la regla violada.
     */
    public function validarElegibilidad(Acta $acta, Usuario $usuario): int
    {
        if (! $usuario->activo) {
            throw CapturaNoPermitidaException::usuarioInactivo();
        }

        if (! $usuario->tieneRol('capturista')) {
            throw CapturaNoPermitidaException::sinRolCapturista();
        }

        $intento = $this->proximoIntento($acta);

        $yaCapturo = Captura::query()
            ->where('acta_id', $acta->id)
            ->where('usuario_id', $usuario->id)
            ->exists();

        if ($yaCapturo) {
            throw CapturaNoPermitidaException::yaCapturoEstaActa($acta->clave_acta);
        }

        return $intento;
    }

    /**
     * Actas capturables por el usuario (cola de asignación): estado que
     * admite un intento pendiente y sin captura previa del usuario.
     *
     * @return Collection<int, Acta>
     */
    public function colaPendiente(Usuario $usuario): Collection
    {
        $yaCapturo = Captura::query()
            ->where('usuario_id', $usuario->id)
            ->pluck('acta_id')
            ->unique();

        return Acta::query()
            ->whereIn('estado', array_keys(self::INTENTO_POR_ESTADO))
            ->whereNotIn('id', $yaCapturo)
            ->orderBy('id')
            ->get();
    }

    /**
     * Los intentos 2 y 3 son siempre ciegas (PTO).
     */
    public function esCiega(int $intento): bool
    {
        return $intento >= 2;
    }
}
