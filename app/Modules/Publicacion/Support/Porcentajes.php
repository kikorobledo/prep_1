<?php

namespace App\Modules\Publicacion\Support;

/**
 * Porcentajes del portal y de la base de datos 18.5.
 *
 * [ABIERTO-03/H-06] Criterio oficial: **cuatro decimales TRUNCADOS, nunca
 * redondeados** (el CSV de prueba muestra p. ej. 13.8137). El truncamiento se
 * aplica con aritmética entera (intdiv) para evitar errores de punto flotante
 * en los bordes.
 */
final class Porcentajes
{
    /** Decimales del criterio oficial. */
    public const DECIMALES = 4;

    /** 10^DECIMALES. */
    private const FACTOR = 10000;

    /**
     * Porcentaje = (parte / total) * 100, truncado a 4 decimales.
     *
     * intdiv(parte * 100 * 10^4 / total) / 10^4  — aritmética entera exacta.
     */
    public static function porcentajeTruncado(int $parte, int $total): float
    {
        if ($total <= 0) {
            return 0.0;
        }

        return intdiv($parte * 100 * self::FACTOR, $total) / self::FACTOR;
    }

    /**
     * Proporción (0..1) truncada a 4 decimales.
     */
    public static function proporcionTruncada(int $parte, int $total): float
    {
        if ($total <= 0) {
            return 0.0;
        }

        return intdiv($parte * self::FACTOR, $total) / self::FACTOR;
    }
}
