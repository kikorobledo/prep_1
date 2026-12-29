<?php

namespace App\Modules\Simulacion\Console\Commands;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Simulacion\Services\SimulacionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Conciliación externa de un corte contra el paquete de referencia (CP-07,
 * Fase 6): compara resumen y agregados contra los totales del CSV de
 * referencia. Es el cierre del simulacro "reproduce cortes y concilia
 * contra CSV de referencia" (Gate 6).
 *
 * Uso:
 *   php artisan simulacion:conciliar --eleccion=GUB
 *   php artisan simulacion:conciliar --corte=12 --referencia=simulacion/REFERENCIA_GUB_20270510.zip
 */
class SimulacionConciliar extends Command
{
    protected $signature = 'simulacion:conciliar
                            {--corte= : ID del corte a conciliar}
                            {--eleccion=GUB : Clave de la elección (usa su último corte)}
                            {--referencia= : Paquete de referencia (por defecto, el más reciente de la elección)}';

    protected $description = 'Concilia un corte contra el CSV de referencia del simulacro (CP-07 externo)';

    public function handle(SimulacionService $simulacion): int
    {
        $corte = $this->resolverCorte();

        if ($corte === null) {
            $this->error('No hay corte que conciliar (indica --corte o --eleccion con cortes publicados).');

            return self::FAILURE;
        }

        $clave = (string) ($corte->eleccion->clave ?? $this->option('eleccion'));
        $referencia = (string) $this->option('referencia');

        if ($referencia === '') {
            $referencia = $this->resolverReferencia($clave);
        }

        if ($referencia === '') {
            $this->error("Sin paquete de referencia para {$clave}: ejecuta simulacion:generar o indica --referencia=.");

            return self::FAILURE;
        }

        try {
            $resultado = $simulacion->conciliarConReferencia($corte, $referencia);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line('Corte: #'.$corte->id.' ('.$corte->etiqueta.')');
        $this->line('Referencia: '.$referencia);

        if ($resultado['concilia']) {
            $this->info('Conciliación externa contra CSV de referencia: CONCILIA ✓');

            return self::SUCCESS;
        }

        $this->error(sprintf('Conciliación externa: %d diferencia(s)', count($resultado['diferencias'])));

        foreach ($resultado['diferencias'] as $dif) {
            $this->line(sprintf('  - %s: persistido=%s esperado=%s', $dif['campo'], var_export($dif['persistido'], true), var_export($dif['esperado'], true)));
        }

        return self::FAILURE;
    }

    private function resolverCorte(): ?CortePublicacion
    {
        $query = CortePublicacion::query()->with('eleccion');

        if ($id = $this->option('corte')) {
            $query->where('id', (int) $id);
        } else {
            $eleccion = Eleccion::query()->where('clave', (string) $this->option('eleccion'))->first();
            $query->where('election_id', $eleccion?->id)
                ->where('estado', CortePublicacion::ESTADO_PUBLICADO)
                ->orderByDesc('numero_corte')
                ->limit(1);
        }

        return $query->first();
    }

    /**
     * Última referencia generada para la elección en el disk private.
     */
    private function resolverReferencia(string $clave): string
    {
        $archivos = Storage::disk('private')->files('simulacion');

        $referencias = array_values(array_filter(
            $archivos,
            fn (string $r): bool => str_contains($r, 'REFERENCIA_'.$clave.'_') && str_ends_with($r, '.zip'),
        ));

        sort($referencias);

        if ($referencias === []) {
            return '';
        }

        return (string) end($referencias);
    }
}
