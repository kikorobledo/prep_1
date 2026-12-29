<?php

namespace App\Modules\Simulacion\Console\Commands;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Simulacion\Services\SimulacionService;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Carga un paquete simulado (ZIP o CSV, estructura 18.5 provisional) en una
 * elección para ensayar el ciclo completo (Fase 6).
 *
 * Uso:
 *   php artisan simulacion:cargar --archivo=simulacion/REFERENCIA_GUB_20270510.zip --eleccion=GUB
 *
 * Idempotente por clave_acta: re-cargar el mismo paquete no duplica actas.
 * Requiere PREP_SIMULADO=true (RD-059/RD-063).
 */
class SimulacionCargar extends Command
{
    protected $signature = 'simulacion:cargar
                            {--archivo= : Ruta del paquete (relativa al disk private o absoluta)}
                            {--eleccion=GUB : Clave de la elección destino}';

    protected $description = 'Carga un paquete CSV/ZIP simulado en la elección (idempotente por clave_acta)';

    public function handle(SimulacionService $simulacion): int
    {
        $archivo = (string) $this->input->getOption('archivo');

        if ($archivo === '') {
            $this->error('Indica --archivo=ruta/del/paquete.zip (o .csv).');

            return self::FAILURE;
        }

        $clave = (string) $this->input->getOption('eleccion');
        $eleccion = Eleccion::query()->where('clave', $clave)->first();

        if ($eleccion === null) {
            $this->error("Elección no encontrada: {$clave}.");

            return self::FAILURE;
        }

        try {
            $resultado = $simulacion->cargarPaquete($eleccion, $archivo);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            '%s carga en %s: %d actas cargadas, %d omitidas (ya existían), %d opciones.',
            SimulacionService::MARCA,
            $eleccion->nombre,
            $resultado['cargadas'],
            $resultado['omitidas'],
            $resultado['opciones'],
        ));
        $this->comment('Siguiente: simulacion:corte --eleccion='.$clave);

        return self::SUCCESS;
    }
}
