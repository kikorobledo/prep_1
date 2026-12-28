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

];
