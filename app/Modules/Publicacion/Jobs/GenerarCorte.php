<?php

namespace App\Modules\Publicacion\Jobs;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Identidad\Models\Usuario;
use App\Modules\Publicacion\Services\PublicacionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Job de generación de corte de publicación (Fase 3).
 *
 * En jornada electoral se programa al menos 3 cortes por hora (PTO); en
 * producción se procesa con Horizon (RD-010). En desarrollo la cola es sync,
 * de modo que el job se ejecuta inline.
 */
class GenerarCorte implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public readonly Eleccion $eleccion,
        public readonly ?int $usuarioId = null,
    ) {}

    public function handle(PublicacionService $publicacion): void
    {
        $actor = $this->usuarioId !== null
            ? Usuario::query()->find($this->usuarioId)
            : null;

        $publicacion->ejecutarCorte($this->eleccion, $actor);
    }
}
