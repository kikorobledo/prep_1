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

];
