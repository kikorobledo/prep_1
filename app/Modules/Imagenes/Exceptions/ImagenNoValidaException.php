<?php

namespace App\Modules\Imagenes\Exceptions;

use RuntimeException;

/**
 * Imagen de acta rechazada (RD-015: carga de archivos segura).
 */
class ImagenNoValidaException extends RuntimeException
{
    public static function mimeNoPermitido(string $mime): self
    {
        return new self(sprintf('Tipo MIME no permitido para imagen de acta: %s', $mime));
    }

    public static function tamanoExcedido(int $bytes, int $maximo): self
    {
        return new self(sprintf('Imagen de %d bytes excede el máximo de %d bytes', $bytes, $maximo));
    }

    public static function archivoIlegible(): self
    {
        return new self('No fue posible leer el archivo de imagen subido.');
    }
}
