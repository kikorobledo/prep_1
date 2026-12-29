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

/*
|--------------------------------------------------------------------------
| Tareas de Operación (Fase 6, §4.11)
|--------------------------------------------------------------------------
|
| Fuera de jornada, de bajo impacto: poda de tokens Sanctum vencidos
| (semanal) y verificación muestral de hashes SHA-256 de objetos publicados
| (mensual; en jornada se recomienda diaria — ver docs/RUNBOOK.md).
*/

Schedule::command('sanctum:prune-expired --hours=24')
    ->weeklyOn(1, '04:00')
    ->withoutOverlapping();

Schedule::command('prep:verificar-hashes --muestra=200')
    ->monthlyOn(6, '03:00')
    ->withoutOverlapping()
    ->onOneServer();
