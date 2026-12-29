<?php

namespace App\Modules\Operacion\Console\Commands;

use App\Modules\Operacion\Services\SaludService;
use Illuminate\Console\Command;

/**
 * Verificación programada de hashes SHA-256 (RD-070, Fase 6).
 *
 * Uso:
 *   php artisan prep:verificar-hashes                 (muestra de 50)
 *   php artisan prep:verificar-hashes --muestra=200
 *
 * Muestrea ArchivoPublicado y ActaImagen, recalcula SHA-256 del contenido y
 * compara contra el hash publicado. Cualquier diferencia es CRÍTICO:
 * indica alteración o pérdida de objetos (respuesta: runbook §Incidentes).
 * Programado mensualmente en routes/console.php; en jornada, diario.
 */
class VerificarHashes extends Command
{
    protected $signature = 'prep:verificar-hashes {--muestra=50 : Objetos a verificar por tabla}';

    protected $description = 'Verifica hashes SHA-256 de una muestra de objetos publicados e imágenes';

    public function handle(SaludService $salud): int
    {
        $muestra = max(1, (int) $this->option('muestra'));

        $resultado = $salud->verificarHashes($muestra);

        if ($resultado['fallos'] === []) {
            $this->info(sprintf(
                'Verificación de hashes: %d objeto(s) verificados, 0 diferencia(s). ✓',
                $resultado['verificados'],
            ));

            return self::SUCCESS;
        }

        $this->error(sprintf(
            'Verificación de hashes: %d de %d objeto(s) con diferencia. CRÍTICO — ver RUNBOOK §Incidentes.',
            count($resultado['fallos']),
            $resultado['verificados'],
        ));

        foreach ($resultado['fallos'] as $fallo) {
            $this->line(sprintf('  - [%s #%s] %s: %s', $fallo['tipo'], $fallo['id'], $fallo['ruta'], $fallo['motivo']));
        }

        return self::FAILURE;
    }
}
