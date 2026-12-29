<?php

namespace App\Modules\Publicacion\Console\Commands;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Jobs\GenerarCorte;
use App\Modules\Publicacion\Services\PublicacionService;
use Illuminate\Console\Command;

/**
 * Genera un corte de publicación (Fase 3, Gate 3).
 *
 * Uso:
 *   php artisan prep:corte --eleccion=GUB
 *   php artisan prep:corte --todos
 *
 * En jornada electoral el scheduler lo ejecuta cada 20 minutos (≥3 cortes por
 * hora, PTO) cuando prep.publicacion.programar_cortes está activo.
 */
class GenerarCorteCommand extends Command
{
    protected $signature = 'prep:corte
                            {--eleccion= : Clave de la elección (GUB, DIP_LOC, AYUN)}
                            {--todos : Genera corte para las tres elecciones}
                            {--sync : Ejecuta inline en vez de encolar}';

    protected $description = 'Genera un corte de publicación (snapshots, agregados, 18.5, hashes)';

    public function handle(PublicacionService $publicacion): int
    {
        $claves = $this->option('todos')
            ? [Eleccion::GUBERNATURA, Eleccion::DIPUTACIONES, Eleccion::AYUNTAMIENTOS]
            : [(string) $this->input->getOption('eleccion')];

        $fallidas = 0;

        foreach ($claves as $clave) {
            $eleccion = Eleccion::query()->where('clave', $clave)->first();

            if ($eleccion === null) {
                $this->error("Elección desconocida: {$clave}");
                $fallidas++;

                continue;
            }

            try {
                if ($this->option('sync')) {
                    $corte = $publicacion->ejecutarCorte($eleccion, auth()->user()?->segUsuario);

                    $this->info(sprintf(
                        'Corte %s #%d %s — hash: %s',
                        $eleccion->clave,
                        $corte->numero_corte,
                        $corte->estado,
                        $corte->hash_paquete ?? '(sin paquete)',
                    ));
                } else {
                    GenerarCorte::dispatch($eleccion, auth()->user()?->segUsuario?->id);

                    $this->info("Corte {$eleccion->clave} encolado (GenerarCorte).");
                }
            } catch (\Throwable $e) {
                $fallidas++;
                $this->error("Fallo en {$eleccion->clave}: {$e->getMessage()}");
            }
        }

        return $fallidas > 0 ? self::FAILURE : self::SUCCESS;
    }
}
