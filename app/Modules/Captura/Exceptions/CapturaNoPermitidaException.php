<?php

namespace App\Modules\Captura\Exceptions;

use App\Modules\Actas\Models\Acta;
use RuntimeException;

/**
 * Captura no permitida por las reglas de la captura redundante (PTO, CP-09).
 *
 * Reglas reforzadas además por trigger de BD (`oltp_capturas_reglas_*`).
 */
class CapturaNoPermitidaException extends RuntimeException
{
    public static function sinRolCapturista(): self
    {
        return new self('El usuario no tiene el rol capturista activo.');
    }

    public static function usuarioInactivo(): self
    {
        return new self('El perfil operativo del usuario está inactivo (RD-057).');
    }

    public static function sinCapturasPendientes(Acta $acta): self
    {
        return new self(sprintf('El acta %s en estado "%s" no admite capturas.', $acta->clave_acta, $acta->estado));
    }

    public static function intentosAgotados(string $claveActa): self
    {
        return new self(sprintf('El acta %s agotó los 3 intentos de captura; corresponde validación.', $claveActa));
    }

    public static function yaCapturoEstaActa(string $claveActa): self
    {
        return new self(sprintf('El capturista ya registró una captura del acta %s (ceguedad PTO: no puede repetir intento).', $claveActa));
    }

    public static function estadoRequiereOtroIntento(string $claveActa, string $estado, int $intentoRequerido): self
    {
        return new self(sprintf(
            'El acta %s en estado "%s" requiere el intento %d, no el solicitado.',
            $claveActa,
            $estado,
            $intentoRequerido,
        ));
    }
}
