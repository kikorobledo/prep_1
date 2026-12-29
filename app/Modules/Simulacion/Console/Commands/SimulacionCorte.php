<?php

namespace App\Modules\Simulacion\Console\Commands;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Services\ConciliacionService;
use App\Modules\Simulacion\Services\SimulacionService;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Ejecuta un corte de publicación de simulacro + conciliación interna
 * (Fase 6). Atajo del ciclo: generar/cargar → corte → conciliar.
 *
 * Uso:
 *   php artisan simulacion:corte --eleccion=GUB
 *
 * El corte se marca con datos [SIMULADO] de origen; la conciliación interna
 * (CP-07) valida resumen/agregados contra recálculo desde oltp.
 * Requiere PREP_SIMULADO=true (RD-059/RD-063).
 */
class SimulacionCorte extends Command
{
    protected $signature = 'simulacion:corte
                            {--eleccion=GUB : Clave de la elección}';

    protected $description = 'Ejecuta un corte de publicación de simulacro y su conciliación interna';

    public function handle(SimulacionService $simulacion, ConciliacionService $conciliacion): int
    {
        $clave = (string) $this->input->getOption('eleccion');
        $eleccion = Eleccion::query()->where('clave', $clave)->first();

        if ($eleccion === null) {
            $this->error("Elección no encontrada: {$clave}.");

            return self::FAILURE;
        }

        try {
            $corte = $simulacion->ejecutarCortePrueba($eleccion);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Corte de simulacro #%d (%s %s) publicado con %d acta(s) contabilizada(s).',
            $corte->id,
            $corte->eleccion->clave,
            $corte->etiqueta,
            (int) $corte->resumen?->actas_contabilizadas,
        ));

        $resultado = $conciliacion->conciliar($corte);

        if ($resultado['concilia']) {
            $this->info('Conciliación interna: CONCILIA ✓');

            return self::SUCCESS;
        }

        $this->error(sprintf('Conciliación interna: %d diferencia(s)', count($resultado['diferencias'])));

        foreach ($resultado['diferencias'] as $dif) {
            $this->line(sprintf('  - %s: persistido=%s recalculado=%s', $dif['campo'], var_export($dif['persistido'], true), var_export($dif['recalculado'], true)));
        }

        return self::FAILURE;
    }
}
