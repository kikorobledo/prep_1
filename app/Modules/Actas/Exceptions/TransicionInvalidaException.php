<?php

namespace App\Modules\Actas\Exceptions;

use RuntimeException;

/**
 * Transición de estado inválida en la máquina de estados del acta (plan §4.4).
 *
 * Reglas: no se retrocede desde `publicada`; toda transición queda auditada.
 */
class TransicionInvalidaException extends RuntimeException
{
    public static function fromTo(string $actual, string $destino): self
    {
        return new self(sprintf(
            'Transición de estado inválida: %s → %s (el acta no admite ese cambio).',
            $actual,
            $destino,
        ));
    }

    public static function desdeEstadoPublicado(string $actual, string $destino): self
    {
        return new self(sprintf(
            'El acta está en estado "%s": la publicación es inmutable y no permite la transición hacia "%s" (PTO/CP-10).',
            $actual,
            $destino,
        ));
    }
}
