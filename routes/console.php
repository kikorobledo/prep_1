<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduler PREP (Fase 3)
|--------------------------------------------------------------------------
|
| Jornada electoral: al menos 3 cortes de publicación por hora (PTO). Se
| habilita SOLO el día de la jornada y con acuerdo del Consejo General
| (PREP_PROGRAMAR_CORTES=true). Fuera de jornada no se programa nada.
*/

if (config('prep.publicacion.programar_cortes')) {
    Schedule::command('prep:corte --todos')
        ->cron('*/20 * * * *')
        ->withoutOverlapping()
        ->onOneServer();
}
