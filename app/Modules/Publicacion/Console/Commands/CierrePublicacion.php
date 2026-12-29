<?php

namespace App\Modules\Publicacion\Console\Commands;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Publicacion\Services\ConciliacionService;
use App\Modules\Publicacion\Services\PublicacionService;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Cierre formal de la publicación de una elección (Fase 8 — entregable
 * "cierre de publicación" del plan).
 *
 * Uso:
 *   php artisan prep:cierre --eleccion=GUB
 *
 * Exige conciliación interna del corte final (CP-07) y verifica los hashes
 * del paquete (RD-070); marca `cerrado` el historial de versiones, conserva
 * el corte final `publicado` (portal/API lo sirven como definitivo) y
 * registra `publicacion.cierre` en auditoría (RD-006). Tras el cierre,
 * `prep:corte` rechaza cortes nuevos para esa elección.
 */
class CierrePublicacion extends Command
{
    protected $signature = 'prep:cierre
                            {--eleccion=GUB : Clave de la elección}';

    protected $description = 'Cierra formalmente la publicación de una elección (Fase 8): concilia, verifica hashes y archiva el historial';

    public function handle(PublicacionService $publicacion, ConciliacionService $conciliacion): int
    {
        $clave = (string) $this->input->getOption('eleccion');
        $eleccion = Eleccion::query()->where('clave', $clave)->first();

        if ($eleccion === null) {
            $this->error("Elección desconocida: {$clave}");

            return self::FAILURE;
        }

        $final = CortePublicacion::query()
            ->where('election_id', $eleccion->id)
            ->where('estado', CortePublicacion::ESTADO_PUBLICADO)
            ->orderByDesc('numero_corte')
            ->first();

        if ($final === null) {
            $this->error("No hay cortes publicados en {$clave}: nada que cerrar.");

            return self::FAILURE;
        }

        // Cierre limpio: la conciliación interna debe conciliar (CP-07).
        $resultado = $conciliacion->conciliar($final);

        if (! $resultado['concilia']) {
            $this->error("Corte #{$final->id} no concilia: no se cierra la publicación.");

            foreach ($resultado['diferencias'] as $dif) {
                $this->line(sprintf('  - %s: persistido=%s recalculado=%s', $dif['campo'], var_export($dif['persistido'], true), var_export($dif['recalculado'], true)));
            }

            $this->comment('Corregir origen y generar un nuevo corte (la publicación es inmutable, CP-10).');

            return self::FAILURE;
        }

        try {
            $resumen = $publicacion->cerrarPublicacion($eleccion);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Publicación de %s CERRADA: corte final #%d (%s) sigue publicado; %d corte(s) del historial marcados cerrado; %d objeto(s) verificados.',
            $resumen['eleccion'],
            $resumen['corte_final'],
            $resumen['etiqueta'],
            count($resumen['cortes_cerrados']),
            $resumen['archivos_verificados'],
        ));
        $this->comment('Auditoría: publicacion.cierre (RD-006). Siguiente: prep:informe-jornada y respaldo post-jornada (RUNBOOK §3.3).');

        return self::SUCCESS;
    }
}
