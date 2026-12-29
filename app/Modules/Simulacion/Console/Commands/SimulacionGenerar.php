<?php

namespace App\Modules\Simulacion\Console\Commands;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Simulacion\Services\SimulacionService;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Genera datos sintéticos [SIMULADO] y su paquete de referencia (Fase 6).
 *
 * Uso:
 *   php artisan simulacion:generar --eleccion=GUB
 *   php artisan simulacion:generar --eleccion=AYUN --municipios=8 --actas-por-municipio=6
 *
 * Crea municipios, casillas, actas esperadas, opciones de voto y actas en
 * oltp con capturas DETERMINISTAS (mismos parámetros ⇒ mismos totales,
 * RD-003), y produce el ZIP de referencia para la conciliación externa.
 * Requiere PREP_SIMULADO=true (RD-059/RD-063).
 */
class SimulacionGenerar extends Command
{
    protected $signature = 'simulacion:generar
                            {--eleccion=GUB : Clave de la elección}
                            {--municipios=5 : Municipios sintéticos a generar}
                            {--actas-por-municipio=4 : Actas por municipio}
                            {--opciones=4 : Opciones de voto sintéticas}';

    protected $description = 'Genera datos sintéticos [SIMULADO] y paquete de referencia para un simulacro';

    public function handle(SimulacionService $simulacion): int
    {
        $clave = (string) $this->input->getOption('eleccion');
        $eleccion = Eleccion::query()->where('clave', $clave)->first();

        if ($eleccion === null) {
            $this->error("Elección no encontrada: {$clave} (ejecuta los seeders de catálogos).");

            return self::FAILURE;
        }

        try {
            $resumen = $simulacion->generarDatos(
                $eleccion,
                max(1, (int) $this->option('municipios')),
                max(1, (int) $this->option('actas-por-municipio')),
                max(1, (int) $this->option('opciones')),
            );

            $referencia = $simulacion->generarReferencia($eleccion);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            '%s datos sintéticos para %s: %d municipios, %d casillas, %d actas, %d opciones.',
            SimulacionService::MARCA,
            $eleccion->nombre,
            $resumen['municipios'],
            $resumen['casillas'],
            $resumen['actas'],
            $resumen['opciones'],
        ));
        $this->line('Referencia: '.storage_path('app/private/'.$referencia));
        $this->comment('Siguiente: simulacion:corte --eleccion='.$clave.' y simulacion:conciliar --eleccion='.$clave);

        return self::SUCCESS;
    }
}
