<?php

namespace App\Modules\Simulacion\Console\Commands;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Operacion\Services\SaludService;
use App\Modules\Publicacion\Services\ConciliacionService;
use App\Modules\Simulacion\Services\SimulacionService;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

/**
 * Ensayo general (Fase 7 — Gate 7: go/no-go a producción).
 *
 * Recorrido automatizado del ciclo completo sobre el ambiente de réplica /
 * simulacro, con veredicto por paso y código de salida explotable:
 *
 *   1. Salud inicial (no crítico)        5. Conciliación externa (CP-07)
 *   2. Datos sintéticos + referencia     6. Verificación de hashes (RD-070)
 *   3. Corte de publicación              7. Salud final
 *   4. Conciliación interna (CP-07)
 *
 * Uso:
 *   php artisan prep:ensayo-general --eleccion=GUB
 *   php artisan prep:ensayo-general --sin-generacion   (usa datos existentes)
 *
 * Requiere PREP_SIMULADO=true (se ejecuta en el ambiente de réplica/simulacro,
 * jamás contra datos oficiales de producción).
 */
class EnsayoGeneral extends Command
{
    protected $signature = 'prep:ensayo-general
                            {--eleccion=GUB : Clave de la elección}
                            {--municipios=5 : Municipios sintéticos (paso 2)}
                            {--actas-por-municipio=4 : Actas por municipio (paso 2)}
                            {--muestra-hashes=50 : Objetos a verificar (paso 6)}
                            {--sin-generacion : Omite la generación de datos sintéticos}';

    protected $description = 'Ensayo general: salud → datos → corte → conciliaciones → hashes (veredicto go/no-go)';

    public function handle(
        SimulacionService $simulacion,
        ConciliacionService $conciliacion,
        SaludService $salud,
    ): int {
        $clave = (string) $this->input->getOption('eleccion');
        $pasos = [];

        $eleccion = Eleccion::query()->where('clave', $clave)->first();

        if ($eleccion === null) {
            $this->error("Elección no encontrada: {$clave} (ejecuta los seeders/ETL de catálogos).");

            return self::FAILURE;
        }

        $this->paso($pasos, '1. salud inicial', function () use ($salud): string {
            $estado = $salud->diagnostico()['estado'];

            if ($estado === 'critico') {
                throw new RuntimeException('Diagnóstico en estado CRÍTICO: resolver antes del ensayo (RUNBOOK §7).');
            }

            return "estado {$estado}";
        });

        $referencia = null;

        $this->paso($pasos, '2. datos sintéticos + referencia', function () use ($simulacion, $eleccion, &$referencia): string {
            if ($this->option('sin-generacion')) {
                $referencia = $simulacion->ultimaReferencia($eleccion->clave);

                return $referencia === null
                    ? 'sin generación; última referencia: ninguna (se usará la existente si hay)'
                    : 'sin generación; '.basename((string) $referencia);
            }

            $resumen = $simulacion->generarDatos(
                $eleccion,
                max(1, (int) $this->option('municipios')),
                max(1, (int) $this->option('actas-por-municipio')),
            );

            $referencia = $simulacion->generarReferencia($eleccion);

            return sprintf('%d actas, referencia %s', $resumen['actas'], basename($referencia));
        });

        $corte = null;

        $this->paso($pasos, '3. corte de publicación', function () use ($simulacion, $eleccion, &$corte): string {
            $corte = $simulacion->ejecutarCortePrueba($eleccion);

            return sprintf('corte #%d (%s) [%s]', $corte->id, $corte->etiqueta, $corte->estado);
        });

        $this->paso($pasos, '4. conciliación interna', function () use ($conciliacion, $corte): string {
            if ($corte === null) {
                throw new RuntimeException('Sin corte.');
            }

            $resultado = $conciliacion->conciliar($corte);

            if (! $resultado['concilia']) {
                throw new RuntimeException(count($resultado['diferencias']).' diferencia(s): '.json_encode($resultado['diferencias']));
            }

            return 'CONCILIA ✓';
        });

        $this->paso($pasos, '5. conciliación externa (CSV de referencia)', function () use ($simulacion, $corte, $eleccion, $referencia): string {
            if ($corte === null) {
                throw new RuntimeException('Sin corte.');
            }

            $ruta = $referencia ?? $simulacion->ultimaReferencia($eleccion->clave);

            if ($ruta === null) {
                throw new RuntimeException('Sin paquete de referencia: ejecute sin --sin-generacion o indique uno vía simulacion:conciliar.');
            }

            $resultado = $simulacion->conciliarConReferencia($corte, $ruta);

            if (! $resultado['concilia']) {
                throw new RuntimeException(count($resultado['diferencias']).' diferencia(s): '.json_encode($resultado['diferencias']));
            }

            return 'CONCILIA ✓ contra '.basename($ruta);
        });

        $this->paso($pasos, '6. verificación de hashes (RD-070)', function () use ($salud): string {
            $resultado = $salud->verificarHashes(max(1, (int) $this->option('muestra-hashes')));

            if ($resultado['fallos'] !== []) {
                throw new RuntimeException(count($resultado['fallos'])." de {$resultado['verificados']} objeto(s) con diferencia.");
            }

            return "{$resultado['verificados']} objeto(s) sin diferencias";
        });

        $this->paso($pasos, '7. salud final', function () use ($salud): string {
            $estado = $salud->diagnostico()['estado'];

            if ($estado === 'critico') {
                throw new RuntimeException('Diagnóstico final en estado CRÍTICO.');
            }

            return "estado {$estado}";
        });

        $fallidos = array_filter($pasos, fn (array $p): bool => $p['estado'] === 'FAIL');

        $this->table(
            ['Paso', 'Estado', 'Detalle'],
            array_map(
                fn (array $p): array => [$p['paso'], $p['estado'], $p['detalle']],
                $pasos,
            ),
        );

        $this->line('');

        if ($fallidos === []) {
            $this->info('ENSAYO GENERAL: OK — apto para el veredicto go/no-go (Gate 7).');

            return self::SUCCESS;
        }

        $this->error(sprintf('ENSAYO GENERAL: %d paso(s) FALLIDO(S) — no apto sin resolution.', count($fallidos)));

        return self::FAILURE;
    }

    /**
     * Ejecuta un paso del ensayo y registra su veredicto.
     *
     * @param  list<array{paso: string, estado: string, detalle: string}>  $pasos
     * @param  callable(): string  $accion
     */
    private function paso(array &$pasos, string $nombre, callable $accion): void
    {
        try {
            $detalle = $accion();

            $pasos[] = ['paso' => $nombre, 'estado' => 'OK', 'detalle' => $detalle];
            $this->line(sprintf('  [%s] %s — %s', 'OK', $nombre, $detalle));
        } catch (Throwable $e) {
            $pasos[] = ['paso' => $nombre, 'estado' => 'FAIL', 'detalle' => $e->getMessage()];
            $this->error(sprintf('  [%s] %s — %s', 'FAIL', $nombre, $e->getMessage()));

            report($e);
        }
    }
}
