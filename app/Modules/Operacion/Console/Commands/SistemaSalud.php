<?php

namespace App\Modules\Operacion\Console\Commands;

use App\Modules\Operacion\Services\SaludService;
use Illuminate\Console\Command;

/**
 * Salud del sistema para operación y monitoreo (Fase 6, §4.11).
 *
 * Uso:
 *   php artisan sistema:salud          (tabla legible)
 *   php artisan sistema:salud --json   (para scrapeo/alertas externas)
 *
 * Códigos de salida: 0 = ok, 1 = degradado, 2 = crítico. Útil como
 * verificación externa (cron/monitoreo institucional); el dashboard de
 * jornada vive en /backoffice/salud (permiso operacion.monitoreo).
 */
class SistemaSalud extends Command
{
    protected $signature = 'sistema:salud {--json : Emite el diagnóstico como JSON}';

    protected $description = 'Diagnóstico de salud del sistema (BD, migraciones, triggers, disco, caché, integridad)';

    public function handle(SaludService $salud): int
    {
        $diagnostico = $salud->diagnostico();

        if ($this->option('json')) {
            $json = json_encode($diagnostico, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $this->line($json === false ? '{}' : $json);
        } else {
            $this->table(
                ['Check', 'Estado', 'Detalle'],
                array_map(
                    fn (array $c): array => [$c['nombre'], strtoupper($c['estado']), $c['detalle']],
                    $diagnostico['checks'],
                ),
            );

            $corte = $diagnostico['corte'];

            if (is_array($corte) && $corte !== []) {
                $this->info('Último corte por elección:');

                foreach ($corte as $clave => $datos) {
                    $this->line(sprintf(
                        '  - %s: corte #%d (%s) [%s] %s',
                        $clave,
                        $datos['id'],
                        $datos['etiqueta'],
                        $datos['estado'],
                        $datos['fecha_hora'],
                    ));
                }
            }

            $this->line('');
            $this->line('Estado global: '.strtoupper((string) $diagnostico['estado']));
        }

        return match ($diagnostico['estado']) {
            'ok' => self::SUCCESS,
            'degradado' => 1,
            default => 2,
        };
    }
}
