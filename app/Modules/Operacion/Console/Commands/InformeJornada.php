<?php

namespace App\Modules\Operacion\Console\Commands;

use App\Modules\Actas\Models\Acta;
use App\Modules\Actas\Models\Incidencia;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Imagenes\Models\ActaImagen;
use App\Modules\Operacion\Services\SaludService;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Publicacion\Services\PublicacionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Pre-informe de jornada (Fase 8 — insumo del post-mortem).
 *
 * Uso:
 *   php artisan prep:informe-jornada                 (todas las elecciones)
 *   php artisan prep:informe-jornada --eleccion=GUB
 *   php artisan prep:informe-jornada --guardar      (guarda en disk private)
 *
 * Consolida métricas operativas: cortes y estado de publicación, actas por
 * tratamiento, resumen del corte final, imágenes, incidencias e integridad
 * global de hashes. Markdown por pantalla o en
 * `storage/app/private/informes/`.
 */
class InformeJornada extends Command
{
    protected $signature = 'prep:informe-jornada
                            {--eleccion= : Clave de la elección (todas si se omite)}
                            {--guardar : Guarda el informe en el disk private}';

    protected $description = 'Pre-informe de jornada (Fase 8): métricas operativas por elección e integridad global';

    public function handle(PublicacionService $publicacion, SaludService $salud): int
    {
        $eleccionOpcion = $this->input->getOption('eleccion');

        $claves = is_string($eleccionOpcion) && $eleccionOpcion !== ''
            ? [$eleccionOpcion]
            : [Eleccion::GUBERNATURA, Eleccion::DIPUTACIONES, Eleccion::AYUNTAMIENTOS];

        $lineas = [
            '# Informe de jornada PREP Michoacán 2027',
            '',
            'Generado: '.now()->toIso8601String(),
            '',
        ];

        if (config('prep.simulado', true)) {
            $lineas[] = '> **[SIMULADO]** Ambiente de desarrollo/QA con datos sintéticos (RD-059/RD-063).';
            $lineas[] = '';
        }

        foreach ($claves as $clave) {
            $eleccion = Eleccion::query()->where('clave', $clave)->first();

            if ($eleccion === null) {
                $this->error("Elección desconocida: {$clave}");

                return self::FAILURE;
            }

            $lineas = array_merge($lineas, $this->seccionEleccion($eleccion, $publicacion));
        }

        // Integridad global (muestra de hashes SHA-256, RD-070).
        $integridad = $salud->verificarHashes(50);

        $lineas[] = '## Integridad global de hashes';
        $lineas[] = '';
        $lineas[] = sprintf(
            '- Objetos verificados: %d · diferencias: %d (%s)',
            $integridad['verificados'],
            count($integridad['fallos']),
            $integridad['fallos'] === [] ? 'sin diferencias ✓' : 'CRÍTICO — RUNBOOK §7',
        );
        $lineas[] = '';

        $informe = implode("\n", $lineas);

        $this->line($informe);

        if ($this->input->getOption('guardar')) {
            $ruta = 'informes/informe_jornada_'.now()->format('Ymd_His').'.md';
            Storage::disk('private')->put($ruta, $informe."\n");

            $this->newLine();
            $this->info('Informe guardado: '.storage_path('app/private/'.$ruta));
        }

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function seccionEleccion(Eleccion $eleccion, PublicacionService $publicacion): array
    {
        $cortes = CortePublicacion::query()
            ->where('election_id', $eleccion->id)
            ->orderByDesc('numero_corte')
            ->get();

        $final = $cortes->firstWhere('estado', CortePublicacion::ESTADO_PUBLICADO);

        $idsActas = Acta::query()->where('election_id', $eleccion->id)->select('id');

        // "Fuera de catálogo" se define por acta_esperada_id NULL
        // (Acta::esFueraDeCatalogo): estable tras la publicación, cuando el
        // estado pasa a `publicada` (CP-08).
        $registradas = Acta::query()->where('election_id', $eleccion->id)
            ->whereNotNull('fecha_acopio')
            ->whereNotNull('acta_esperada_id')
            ->count();

        $lineas = [
            "## {$eleccion->clave} — {$eleccion->nombre}",
            '',
            '- Publicación: **'.($publicacion->estaCerrada($eleccion) ? 'CERRADA' : 'ABIERTA').'**',
            sprintf('- Actas: registradas %d · contabilizadas %d · no contabilizadas %d · fuera de catálogo %d · publicadas %d',
                $registradas,
                Acta::query()->where('election_id', $eleccion->id)->where('contabilizada', true)->count(),
                Acta::query()->where('election_id', $eleccion->id)->where('contabilizada', false)->count(),
                Acta::query()->where('election_id', $eleccion->id)->whereNull('acta_esperada_id')->count(),
                Acta::query()->where('election_id', $eleccion->id)
                    ->whereIn('estado', [Acta::ESTADO_PUBLICADA, Acta::ESTADO_EMPAQUETADA, Acta::ESTADO_ARCHIVADA])
                    ->count(),
            ),
            sprintf('- Imágenes de acta: %d', ActaImagen::query()->whereIn('acta_id', $idsActas)->count()),
            sprintf(
                '- Incidencias: abiertas %d · en proceso %d · resueltas %d',
                Incidencia::query()->whereIn('acta_id', $idsActas)->where('estado', 'abierta')->count(),
                Incidencia::query()->whereIn('acta_id', $idsActas)->where('estado', 'en_proceso')->count(),
                Incidencia::query()->whereIn('acta_id', $idsActas)->where('estado', 'resuelta')->count(),
            ),
            '',
        ];

        if ($final === null) {
            $lineas[] = '- Cortes: sin cortes publicados.';
            $lineas[] = '';

            return $lineas;
        }

        $resumen = $final->resumen;

        $lineas[] = sprintf(
            '- Corte final: #%d (%s) · C_CS %d · MR %d · RP %d · contabilizadas %d/%s · participación %s%%',
            $final->id,
            $final->etiqueta,
            (int) $resumen?->total_votos_c_cs,
            (int) $resumen?->total_votos_mr,
            (int) $resumen?->total_votos_rp,
            (int) $resumen?->actas_contabilizadas,
            (string) $resumen?->actas_registradas,
            (string) $resumen?->porcentaje_participacion,
        );
        $lineas[] = '';
        $lineas[] = '| Corte | Etiqueta | Estado | Fecha |';
        $lineas[] = '|---|---|---|---|';

        foreach ($cortes as $corte) {
            $lineas[] = sprintf(
                '| #%d | %s | %s | %s |',
                $corte->id,
                $corte->etiqueta,
                $corte->estado,
                $corte->fecha_hora->toIso8601String(),
            );
        }

        $lineas[] = '';

        return $lineas;
    }
}
