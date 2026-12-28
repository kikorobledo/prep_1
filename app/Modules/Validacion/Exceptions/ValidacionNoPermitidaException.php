<?php

namespace App\Modules\Validacion\Exceptions;

use RuntimeException;

/**
 * Validación no permitida (separación de funciones, plan §2.1/§7).
 */
class ValidacionNoPermitidaException extends RuntimeException
{
    public static function actaNoEnValidacion(string $claveActa, string $estado): self
    {
        return new self(sprintf('El acta %s no está en validación (estado: %s).', $claveActa, $estado));
    }

    public static function decisionInvalida(string $decision): self
    {
        return new self(sprintf('Decisión de validación inválida: %s (contabilizada|no_contabilizada).', $decision));
    }

    public static function tipificacionInvalida(string $tipificacion): self
    {
        return new self(sprintf('Tipificación inválida: %s.', $tipificacion));
    }

    public static function requiereCoordinador(string $claveActa): self
    {
        return new self(sprintf(
            'Contabilizar el acta %s tras una discrepancia de capturas requiere autorización de la Coordinación de Validación (autorización excepcional, plan §2.1).',
            $claveActa,
        ));
    }

    public static function coordinadorSinPermiso(): self
    {
        return new self('El coordinador indicado no tiene el permiso validacion.autorizar.');
    }
}
