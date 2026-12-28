<?php

namespace App\Modules\Portal\Services;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Models\ActaPublicada;
use App\Modules\Publicacion\Models\ArchivoPublicado;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Publicacion\Models\ResultadoAgregado;
use App\Modules\Publicacion\Models\ResumenCorte;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Servicio de lectura del portal público (Fase 4, Gate 4).
 *
 * Regla de oro (RD-065/D-10): el portal lee EXCLUSIVAMENTE de `pub`
 * (snapshots congelados, agregados, cortes y archivos) más el catálogo de
 * referencia `cat` (claves y nombres) y los objetos de almacenamiento.
 * NUNCA consulta tablas `oltp`: lo que se muestra es exactamente lo
 * publicado y sellado con hash en su corte.
 *
 * Consultas costosas cacheadas (TTL config prep.publicacion.cache_ttl); en
 * producción el store es Redis.
 */
class PortalService
{
    /**
     * Elección por clave (catálogo de referencia).
     */
    public function eleccion(string $clave): ?Eleccion
    {
        return Cache::remember("portal:eleccion:{$clave}", $this->ttl(), fn (): ?Eleccion => Eleccion::query()
            ->where('clave', $clave)
            ->first());
    }

    /**
     * Elecciones activas con su último corte publicado (portada).
     *
     * @return Collection<int, array{eleccion: Eleccion, corte: CortePublicacion|null, resumen: ResumenCorte|null}>
     */
    public function portada(): Collection
    {
        return Cache::remember('portal:portada', $this->ttl(), function (): Collection {
            return Eleccion::query()
                ->where('activa', true)
                ->orderBy('clave')
                ->get()
                ->map(function (Eleccion $eleccion): array {
                    $corte = CortePublicacion::query()
                        ->where('election_id', $eleccion->id)
                        ->where('estado', CortePublicacion::ESTADO_PUBLICADO)
                        ->orderByDesc('numero_corte')
                        ->first();

                    return [
                        'eleccion' => $eleccion,
                        'corte' => $corte,
                        'resumen' => $corte !== null ? $corte->resumen : null,
                    ];
                });
        });
    }

    /**
     * Historial de cortes publicados de una elección (más reciente primero).
     *
     * @return Collection<int, CortePublicacion>
     */
    public function cortes(Eleccion $eleccion): Collection
    {
        return CortePublicacion::query()
            ->where('election_id', $eleccion->id)
            ->where('estado', CortePublicacion::ESTADO_PUBLICADO)
            ->orderByDesc('numero_corte')
            ->get();
    }

    /**
     * Corte a mostrar: el solicitado (si está publicado) o el más reciente.
     */
    public function corte(Eleccion $eleccion, ?int $corteId = null): ?CortePublicacion
    {
        $query = CortePublicacion::query()
            ->where('election_id', $eleccion->id)
            ->where('estado', CortePublicacion::ESTADO_PUBLICADO);

        if ($corteId !== null) {
            $query->where('id', $corteId);
        }

        return $query->orderByDesc('numero_corte')->first();
    }

    /**
     * Resultados agregados del corte con sus nombres (opción, distrito,
     * municipio). Filtros: nivel, id_distrito, id_municipio.
     *
     * @param  array<string, int|string|null>  $filtros
     * @return Collection<int, ResultadoAgregado>
     */
    public function resultados(CortePublicacion $corte, array $filtros = []): Collection
    {
        $key = sprintf(
            'portal:resultados:%d:%s:%s:%s',
            $corte->id,
            (string) ($filtros['nivel'] ?? ''),
            (string) ($filtros['id_distrito'] ?? ''),
            (string) ($filtros['id_municipio'] ?? ''),
        );

        return Cache::remember($key, $this->ttl(), function () use ($corte, $filtros): Collection {
            $query = ResultadoAgregado::query()
                ->with(['opcion', 'distrito', 'municipio'])
                ->where('corte_id', $corte->id);

            if (! empty($filtros['nivel'])) {
                $query->where('nivel', $filtros['nivel']);
            }

            if (! empty($filtros['id_distrito'])) {
                $query->where('id_distrito', (int) $filtros['id_distrito']);
            }

            if (! empty($filtros['id_municipio'])) {
                $query->where('id_municipio', (int) $filtros['id_municipio']);
            }

            return $query
                ->orderBy('nivel')
                ->orderBy('id_distrito')
                ->orderBy('id_municipio')
                ->orderBy('orden')
                ->get();
        });
    }

    /**
     * Actas publicadas de una elección (snapshot congelado), con búsqueda
     * opcional por clave de acta o de casilla ("Tu Sección").
     *
     * @param  array<string, string|null>  $filtros
     * @return Collection<int, ActaPublicada>
     */
    public function actas(Eleccion $eleccion, array $filtros = []): Collection
    {
        $query = ActaPublicada::query()
            ->where('election_id', $eleccion->id)
            ->whereHas('corte', fn ($q) => $q->where('estado', CortePublicacion::ESTADO_PUBLICADO))
            ->orderByDesc('id');

        if (! empty($filtros['clave_acta'])) {
            $query->where('datos_snapshot->CLAVE_ACTA', 'like', '%'.$filtros['clave_acta'].'%');
        }

        if (! empty($filtros['clave_casilla'])) {
            $query->where('datos_snapshot->CLAVE_CASILLA', 'like', '%'.$filtros['clave_casilla'].'%');
        }

        return $query->limit(500)->get();
    }

    /**
     * Acta publicada por clave de acta (último corte que la contiene).
     */
    public function acta(Eleccion $eleccion, string $claveActa): ?ActaPublicada
    {
        return ActaPublicada::query()
            ->where('election_id', $eleccion->id)
            ->where('datos_snapshot->CLAVE_ACTA', $claveActa)
            ->whereHas('corte', fn ($q) => $q->where('estado', CortePublicacion::ESTADO_PUBLICADO))
            ->latest('id')
            ->first();
    }

    /**
     * Archivos del paquete 18.5 de una elección (todos los cortes publicados).
     *
     * @return Collection<int, ArchivoPublicado>
     */
    public function archivos(Eleccion $eleccion): Collection
    {
        return ArchivoPublicado::query()
            ->where('election_id', $eleccion->id)
            ->whereHas('corte', fn ($q) => $q->where('estado', CortePublicacion::ESTADO_PUBLICADO))
            ->orderByDesc('corte_id')
            ->orderBy('tipo')
            ->get();
    }

    private function ttl(): int
    {
        return (int) config('prep.publicacion.cache_ttl', 300);
    }
}
