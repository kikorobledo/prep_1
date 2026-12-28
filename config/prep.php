<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Contraseña del usuario administrador de desarrollo
    |--------------------------------------------------------------------------
    |
    | Solo para seeders de desarrollo/QA (RD-059: datos sintéticos fuera del
    | IEM). En producción las cuentas se crean con MFA obligatorio y
    | credenciales individuales (RD-053/RD-054); esta clave debe cambiarse o
    | eliminarse del ambiente.
    |
    */

    'seed_admin_password' => env('SEED_ADMIN_PASSWORD', 'CambiarEnProduccion1!'),

    /*
    |--------------------------------------------------------------------------
    | Imágenes de acta (RD-015/RD-070)
    |--------------------------------------------------------------------------
    */

    'imagenes_actas' => [
        // MIME reales validados con finfo (nunca la extensión del cliente).
        'mimes_permitidos' => ['image/png', 'image/jpeg', 'image/tiff'],
        'max_bytes' => env('PREP_IMAGENES_MAX_BYTES', 20 * 1024 * 1024),
    ],

    /*
    |--------------------------------------------------------------------------
    | Operación (bitácora de acopio)
    |--------------------------------------------------------------------------
    */

    // Sede CATD del ambiente (en producción: sede real de cada consejo).
    'catd_sede' => env('PREP_CATD_SEDE', 'sintetico'),

    /*
    |--------------------------------------------------------------------------
    | Datos simulados (RD-059/RD-063)
    |--------------------------------------------------------------------------
    |
    | En desarrollo/QA todos los datos son SINTÉTICOS y se marcan de forma
    | visible (snapshots, LEEME 18.5, CSV). En producción debe ser false.
    |
    */

    'simulado' => env('PREP_SIMULADO', true),

    /*
    |--------------------------------------------------------------------------
    | Publicación (Fase 3, Gate 3)
    |--------------------------------------------------------------------------
    */

    'publicacion' => [
        // Disk fuera del webroot para paquetes 18.5 (descargas autorizadas).
        'disk' => env('PREP_PUBLICACION_DISK', 'private'),

        // TTL de caché de la API pública (segundos).
        'cache_ttl' => env('PREP_API_CACHE_TTL', 300),

        // En jornada electoral: scheduler cada 20 min (≥3 cortes/hora, PTO).
        // Habilitar SOLO el día de la jornada con acuerdo del Consejo.
        'programar_cortes' => env('PREP_PROGRAMAR_CORTES', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Ingesta de integraciones (Fase 5, §4.9 — PREP Casilla / CRID / CATD)
    |--------------------------------------------------------------------------
    |
    | Recepción segura de imágenes y metadatos: tokens Sanctum de ability
    | `ingesta` con expiración (RD-056), validación en servidor (RD-011),
    | allowlist de orígenes (A10/SSRF) y rate limiting (RD-073).
    | Idempotencia por (acta, hash): el reenvío no duplica.
    |
    */

    'ingesta' => [
        // Allowlist de orígenes (valores del enum oltp_actas_imagenes.origen).
        'origenes_permitidos' => ['CATD', 'Casilla', 'PREP_Casilla'],

        // Tamaño máximo por imagen.
        'max_bytes' => env('PREP_INGESTA_MAX_BYTES', 20 * 1024 * 1024),

        // Rate limit del endpoint de ingesta (RD-073).
        'rate_limit' => env('PREP_INGESTA_RATE_LIMIT', '30,1'),

        // Expiración por defecto de los tokens de servicio (días, RD-056).
        'token_dias' => (int) env('PREP_INGESTA_TOKEN_DIAS', 365),
    ],

];
