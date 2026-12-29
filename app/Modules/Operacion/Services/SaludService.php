<?php

namespace App\Modules\Operacion\Services;

use App\Modules\Imagenes\Models\ActaImagen;
use App\Modules\Publicacion\Models\ArchivoPublicado;
use App\Modules\Publicacion\Models\CortePublicacion;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Salud del sistema (Fase 6, §4.11 — Operación).
 *
 * Diagnóstico agregado para el día de la jornada: base de datos, migraciones,
 * objetos de inmutabilidad (triggers/vistas), almacenamiento, caché, corte más
 * reciente por elección, tokens podables y muestra de integridad de hashes.
 *
 * Lo consumen: `sistema:salud` (CLI/monitoreo), `/backoffice/salud`
 * (dashboard de jornada, permiso operacion.monitoreo) y `prep:verificar-hashes`
 * (verificación programada de hashes, RD-070).
 */
class SaludService
{
    /**
     * Triggers de inmutabilidad/auditoría creados por la migración
     * 2026_12_28_100004 (lista INMUTABLES). Su ausencia implica que la
     * inmutabilidad (CP-10/RD-070) ya NO está garantizada por BD.
     */
    public const TRIGGERS_ESPERADOS = 14;

    /** Vistas de solo lectura (v_*_consulta) de la misma migración. */
    public const VISTAS_ESPERADAS = 4;

    /** Muestra de integridad rápida (profundidad: prep:verificar-hashes). */
    public const MUESTRA_INTEGRIDAD = 5;

    /**
     * @return array{
     *     estado: string,
     *     generado: string,
     *     checks: list<array{nombre: string, estado: string, detalle: string}>,
     *     corte: array<string, mixed>|null,
     * }
     */
    public function diagnostico(): array
    {
        $checks = [
            $this->checkBaseDatos(),
            $this->checkMigraciones(),
            $this->checkInmutabilidad(),
            $this->checkDisco(),
            $this->checkCache(),
            $this->checkCola(),
            $this->checkTokens(),
            $this->checkIntegridad(),
        ];

        $estados = array_map(fn (array $c): string => $c['estado'], $checks);

        $estado = in_array('critico', $estados, true) ? 'critico' : (in_array('degradado', $estados, true) ? 'degradado' : 'ok');

        return [
            'estado' => $estado,
            'generado' => now()->toIso8601String(),
            'checks' => $checks,
            'corte' => $this->contextoCortes(),
        ];
    }

    /**
     * Verifica SHA-256 de una muestra de objetos publicados e imágenes
     * (RD-070). Devuelve fallos por objeto (ruta + motivo).
     *
     * @return array{verificados: int, fallos: list<array<string, string>>}
     */
    public function verificarHashes(int $muestra = 50): array
    {
        $fallos = [];
        $verificados = 0;

        $archivos = ArchivoPublicado::query()
            ->inRandomOrder()
            ->limit($muestra)
            ->get();

        foreach ($archivos as $archivo) {
            $verificados++;
            $disco = Storage::disk((string) config('prep.publicacion.disk', 'private'));

            if (! $disco->exists($archivo->ruta)) {
                $fallos[] = ['tipo' => 'archivo_publicado', 'id' => (string) $archivo->id, 'ruta' => $archivo->ruta, 'motivo' => 'objeto ausente'];

                continue;
            }

            $contenido = $disco->get($archivo->ruta);

            if ($contenido === null || hash('sha256', $contenido) !== $archivo->hash_sha256) {
                $fallos[] = ['tipo' => 'archivo_publicado', 'id' => (string) $archivo->id, 'ruta' => $archivo->ruta, 'motivo' => 'hash no coincide'];
            }
        }

        $imagenes = ActaImagen::query()
            ->inRandomOrder()
            ->limit($muestra)
            ->get();

        foreach ($imagenes as $imagen) {
            $verificados++;
            $disco = Storage::disk('private');

            if (! $disco->exists($imagen->objeto_ruta)) {
                $fallos[] = ['tipo' => 'imagen', 'id' => (string) $imagen->id, 'ruta' => $imagen->objeto_ruta, 'motivo' => 'objeto ausente'];

                continue;
            }

            $contenido = $disco->get($imagen->objeto_ruta);

            if ($contenido === null || hash('sha256', $contenido) !== $imagen->hash_sha256) {
                $fallos[] = ['tipo' => 'imagen', 'id' => (string) $imagen->id, 'ruta' => $imagen->objeto_ruta, 'motivo' => 'hash no coincide'];
            }
        }

        return ['verificados' => $verificados, 'fallos' => $fallos];
    }

    // ---------------------------------------------------------------------
    // Checks
    // ---------------------------------------------------------------------

    /**
     * @return array{nombre: string, estado: string, detalle: string}
     */
    private function checkBaseDatos(): array
    {
        try {
            $version = (string) DB::selectOne('SELECT VERSION() AS v')->v;

            return ['nombre' => 'base_de_datos', 'estado' => 'ok', 'detalle' => "conexión activa (MySQL {$version})"];
        } catch (Throwable $e) {
            report($e);

            return ['nombre' => 'base_de_datos', 'estado' => 'critico', 'detalle' => 'sin conexión: '.$e->getMessage()];
        }
    }

    /**
     * @return array{nombre: string, estado: string, detalle: string}
     */
    private function checkMigraciones(): array
    {
        try {
            // Alias del contenedor (la interfaz no está enlazada directamente).
            $repository = app('migration.repository');
            $migrator = app(Migrator::class);

            $nombres = array_keys($migrator->getMigrationFiles($migrator->paths()));
            $pendientes = array_values(array_diff($nombres, $repository->getRan()));
            $n = count($pendientes);

            return [
                'nombre' => 'migraciones',
                'estado' => $n === 0 ? 'ok' : 'critico',
                'detalle' => $n === 0 ? 'al día' : "{$n} pendiente(s): ".implode(', ', $pendientes),
            ];
        } catch (Throwable $e) {
            report($e);

            return ['nombre' => 'migraciones', 'estado' => 'critico', 'detalle' => 'no evaluables: '.$e->getMessage()];
        }
    }

    /**
     * @return array{nombre: string, estado: string, detalle: string}
     */
    private function checkInmutabilidad(): array
    {
        try {
            // Conteos vía information_schema (MySQL). En PostgreSQL el
            // equivalente usa pg_trigger/pg_views — ver docs/DESVIACIONES_MYSQL.md.
            $triggers = (int) DB::selectOne(
                'SELECT COUNT(*) AS n FROM information_schema.triggers WHERE trigger_schema = DATABASE()',
            )->n;

            $vistas = (int) DB::selectOne(
                'SELECT COUNT(*) AS n FROM information_schema.views WHERE table_schema = DATABASE()',
            )->n;

            $ok = $triggers >= self::TRIGGERS_ESPERADOS && $vistas >= self::VISTAS_ESPERADAS;

            return [
                'nombre' => 'inmutabilidad_bd',
                'estado' => $ok ? 'ok' : 'critico',
                'detalle' => sprintf(
                    'triggers %d/%d, vistas %d/%d',
                    $triggers,
                    self::TRIGGERS_ESPERADOS,
                    $vistas,
                    self::VISTAS_ESPERADAS,
                ),
            ];
        } catch (Throwable $e) {
            report($e);

            return ['nombre' => 'inmutabilidad_bd', 'estado' => 'critico', 'detalle' => 'no evaluable: '.$e->getMessage()];
        }
    }

    /**
     * @return array{nombre: string, estado: string, detalle: string}
     */
    private function checkDisco(): array
    {
        $sonda = 'salud/probe_'.uniqid();

        try {
            $disco = Storage::disk('private');
            $disco->put($sonda, 'probe');
            $disco->delete($sonda);

            return ['nombre' => 'almacenamiento_privado', 'estado' => 'ok', 'detalle' => 'escritura verificada'];
        } catch (Throwable $e) {
            report($e);

            return ['nombre' => 'almacenamiento_privado', 'estado' => 'critico', 'detalle' => 'sin escritura: '.$e->getMessage()];
        }
    }

    /**
     * @return array{nombre: string, estado: string, detalle: string}
     */
    private function checkCache(): array
    {
        $nombre = (string) config('cache.default');
        $clave = 'salud:probe';

        try {
            $cache = Cache::store($nombre);
            // Sondeo de ida y vuelta (add con TTL + lectura): compatible con
            // cualquier store (array/file/database/redis), sin métodos propios.
            $cache->add($clave, '1', 5);
            $responde = $cache->get($clave) === '1';
            $cache->forget($clave);

            return [
                'nombre' => 'cache',
                'estado' => $responde ? 'ok' : 'critico',
                'detalle' => "store {$nombre}",
            ];
        } catch (Throwable $e) {
            report($e);

            return ['nombre' => 'cache', 'estado' => 'critico', 'detalle' => "store {$nombre} sin responder"];
        }
    }

    /**
     * @return array{nombre: string, estado: string, detalle: string}
     */
    private function checkCola(): array
    {
        $conexion = (string) config('queue.default');

        return [
            'nombre' => 'cola',
            'estado' => 'ok',
            'detalle' => "conector {$conexion} (trabajadores: ver runbook §Monitoreo)",
        ];
    }

    /**
     * @return array{nombre: string, estado: string, detalle: string}
     */
    private function checkTokens(): array
    {
        try {
            $podables = (int) DB::table('personal_access_tokens')->where('expires_at', '<', now())->count();

            return [
                'nombre' => 'tokens_servicio',
                'estado' => $podables > 100 ? 'degradado' : 'ok',
                'detalle' => $podables === 0
                    ? 'sin tokens expirados'
                    : "{$podables} token(s) expirado(s) por podar (sanctum:prune-expired)",
            ];
        } catch (Throwable $e) {
            report($e);

            return ['nombre' => 'tokens_servicio', 'estado' => 'degradado', 'detalle' => 'no evaluable'];
        }
    }

    /**
     * Muestra rápida de integridad SHA-256 (RD-070); la verificación
     * profunda la hace prep:verificar-hashes.
     *
     * @return array{nombre: string, estado: string, detalle: string}
     */
    private function checkIntegridad(): array
    {
        try {
            $resultado = $this->verificarHashes(self::MUESTRA_INTEGRIDAD);
        } catch (Throwable $e) {
            report($e);

            return ['nombre' => 'integridad_hashes', 'estado' => 'degradado', 'detalle' => 'no evaluable'];
        }

        if ($resultado['fallos'] === []) {
            return [
                'nombre' => 'integridad_hashes',
                'estado' => 'ok',
                'detalle' => $resultado['verificados'] === 0
                    ? 'sin objetos que verificar'
                    : $resultado['verificados'].' objeto(s) verificados sin diferencias',
            ];
        }

        return [
            'nombre' => 'integridad_hashes',
            'estado' => 'critico',
            'detalle' => count($resultado['fallos']).' de '.$resultado['verificados'].' objeto(s) con hash/objeto inconsistente',
        ];
    }

    /**
     * Contexto de jornada: último corte por elección.
     *
     * @return array<string, mixed>|null
     */
    private function contextoCortes(): ?array
    {
        $cortes = CortePublicacion::query()
            ->with('eleccion')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $porEleccion = [];

        foreach ($cortes as $corte) {
            $clave = $corte->eleccion->clave;

            if (! isset($porEleccion[$clave])) {
                $porEleccion[$clave] = [
                    'id' => $corte->id,
                    'numero_corte' => $corte->numero_corte,
                    'etiqueta' => $corte->etiqueta,
                    'estado' => $corte->estado,
                    'fecha_hora' => $corte->fecha_hora->toIso8601String(),
                ];
            }
        }

        return $porEleccion === [] ? null : $porEleccion;
    }
}
