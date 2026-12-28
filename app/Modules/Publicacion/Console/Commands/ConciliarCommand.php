<?php

namespace App\Modules\Publicacion\Console\Commands;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Publicacion\Services\ConciliacionService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Conciliación interna de un corte (Gate 3, CP-07).
 *
 * Uso:
 *   php artisan prep:conciliar --corte=12
 *   php artisan prep:conciliar --eleccion=GUB   (último corte publicado)
 *
 * Compara el resumen/agregados persistidos contra un recálculo desde oltp.
 * Si hay diferencias, NO corrige: la publicación es inmutable (CP-10) y una
 * corrección exige un nuevo corte.
 */
class ConciliarCommand extends Command
{
    protected $signature = 'prep:conciliar
                            {--corte= : ID del corte a conciliar}
                            {--eleccion= : Clave de la elección (usa su último corte publicado)}';

    protected $description = 'Concilia un corte de publicación contra recálculo desde oltp';

    public function handle(ConciliacionService $conciliacion): int
    {
        $cortes = $this->resolverCortes();

        if ($cortes->isEmpty()) {
            $this->error('No hay cortes que conciliar (indica --corte o --eleccion).');

            return self::FAILURE;
        }

        $fallidas = 0;

        foreach ($cortes as $corte) {
            $resultado = $conciliacion->conciliar($corte);

            if ($resultado['concilia']) {
                $this->info(sprintf('Corte #%d (%s %s): CONCILIA ✓', $corte->id, $corte->eleccion->clave, $corte->etiqueta));

                continue;
            }

            $fallidas++;
            $this->error(sprintf('Corte #%d (%s %s): %d diferencia(s)', $corte->id, $corte->eleccion->clave, $corte->etiqueta, count($resultado['diferencias'])));

            foreach ($resultado['diferencias'] as $dif) {
                $this->line(sprintf('  - %s: persistido=%s recalculado=%s', $dif['campo'], var_export($dif['persistido'], true), var_export($dif['recalculado'], true)));
            }
        }

        return $fallidas > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return Collection<int, CortePublicacion>
     */
    private function resolverCortes(): Collection
    {
        $query = CortePublicacion::query()->with('eleccion');

        if ($id = $this->option('corte')) {
            $query->where('id', (int) $id);
        } elseif ($clave = $this->option('eleccion')) {
            $eleccion = Eleccion::query()->where('clave', $clave)->first();
            $query->where('election_id', $eleccion?->id)
                ->where('estado', CortePublicacion::ESTADO_PUBLICADO)
                ->orderByDesc('numero_corte')
                ->limit(1);
        } else {
            $query->where('estado', CortePublicacion::ESTADO_PUBLICADO)->orderByDesc('id')->limit(10);
        }

        return $query->get();
    }
}
