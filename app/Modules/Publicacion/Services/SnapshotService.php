<?php

namespace App\Modules\Publicacion\Services;

use App\Modules\Actas\Models\Acta;
use App\Modules\Catalogos\Models\MapeoEstadoExportacion;
use App\Modules\Imagenes\Models\ActaImagen;
use App\Modules\Publicacion\Models\ActaPublicada;
use App\Modules\Publicacion\Models\CortePublicacion;

/**
 * Snapshots inmutables de publicación (D-07, CP-10).
 *
 * Cada acta publicada se congela como fila del acta "tal como se publicó"
 * (estructura 18.5 provisional — ver Exportacion185Service y ABIERTO-06) con
 * hash SHA-256 sobre su JSON canónico (claves ordenadas recursivamente).
 *
 * El snapshot incluye la ruta del objeto de imagen (congelada en el momento de
 * la publicación) para que la API pública sirva imágenes leyendo EXCLUSIVAMENTE
 * de pub + almacenamiento de objetos, sin tocar tablas oltp.
 */
class SnapshotService
{
    /**
     * Construye la estructura 18.5 (provisional) del acta.
     *
     * @return array<string, mixed>
     */
    public function construirSnapshot(Acta $acta): array
    {
        $acta->loadMissing(['casilla.municipio', 'casilla.distrito', 'casilla.seccion', 'eleccion']);

        $captura = $acta->capturas()->orderByDesc('intento')->first();
        $datos = $captura !== null ? $captura->datos : [];

        $imagen = ActaImagen::query()
            ->where('acta_id', $acta->id)
            ->where('es_principal', true)
            ->first();

        $estadoExportacion = MapeoEstadoExportacion::query()
            ->where('estado_interno', $acta->estado)
            ->value('valor_csv');

        return [
            'CLAVE_ACTA' => $acta->clave_acta,
            'ID_ELECCION' => $acta->eleccion?->clave,
            'TIPO_ACTA' => $acta->tipo_acta,
            'CLAVE_CASILLA' => $acta->casilla?->clave_casilla,
            'ID_MUNICIPIO' => $acta->casilla?->municipio_id,
            'ID_DISTRITO' => $acta->casilla?->distrito_id,
            'ID_SECCION' => $acta->casilla?->seccion_id,
            'ESTADO_ACTA' => $estadoExportacion ?? $acta->estado,
            // CONTABILIZADA: regla de oro para reproducir sumas (filtrar =1).
            // Fuera de catálogo y no contabilizadas publican 0 (no suman).
            'CONTABILIZADA' => $acta->contabilizada === true ? 1 : 0,
            'TOTAL_VOTOS_CALCULADO' => $this->totalCalculado($datos),
            'NO_REGISTRADAS' => (int) ($datos['no_registradas'] ?? 0),
            'NULOS' => (int) ($datos['nulos'] ?? 0),
            'VOTOS' => array_map('intval', (array) ($datos['votos'] ?? [])),
            'OBSERVACIONES' => $acta->observaciones,
            'FUERA_DE_CATALOGO' => $acta->esFueraDeCatalogo(),
            'MOTIVO_NO_CONTABILIZACION' => $acta->motivo_no_contabilizacion,
            'HASH_IMAGEN' => $imagen?->hash_sha256,
            'IMAGEN_RUTA' => $imagen?->objeto_ruta,
            // Marca visible de datos de prueba (riesgo "datos simulados tratados
            // como reales", plan §9): en producción PREP_SIMULADO=false.
            'SIMULADO' => (bool) config('prep.simulado', true),
            'PUBLICADO_EN' => now()->toIso8601String(),
        ];
    }

    /**
     * Crea el snapshot inmutable de un acta candidata a publicación.
     */
    public function publicar(CortePublicacion $corte, Acta $acta): ActaPublicada
    {
        $snapshot = $this->construirSnapshot($acta);

        return ActaPublicada::query()->create([
            'corte_id' => $corte->id,
            'acta_id' => $acta->id,
            'election_id' => $corte->election_id,
            'datos_snapshot' => $snapshot,
            'hash_snapshot' => $this->hashDe($snapshot),
            'imagen_hash' => $snapshot['HASH_IMAGEN'],
        ]);
    }

    /**
     * Hash SHA-256 del JSON canónico (claves ordenadas recursivamente,
     * sin Unicode/slashes escapados) — verificable en descarga (RD-070).
     *
     * @param  array<string, mixed>  $datos
     */
    public function hashDe(array $datos): string
    {
        return hash('sha256', $this->canonicalizar($datos));
    }

    /**
     * @param  array<array-key, mixed>  $datos
     */
    public function canonicalizar(array $datos): string
    {
        $ordenado = $this->ksortRecursivo($datos);

        return json_encode($ordenado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<array-key, mixed>  $datos
     * @return array<array-key, mixed>
     */
    private function ksortRecursivo(array $datos): array
    {
        foreach ($datos as $clave => $valor) {
            if (is_array($valor)) {
                $datos[$clave] = $this->ksortRecursivo($valor);
            }
        }

        ksort($datos);

        return $datos;
    }

    /**
     * TOTAL_VOTOS_CALCULADO: suma de todos los campos numéricos de la captura
     * (base de agregados; NO se usa TOTAL_VOTOS_ASENTADO — plan §2.2).
     *
     * @param  array<string, mixed>  $datos
     */
    private function totalCalculado(array $datos): int
    {
        return array_sum(array_map('intval', (array) ($datos['votos'] ?? [])))
            + (int) ($datos['no_registradas'] ?? 0)
            + (int) ($datos['nulos'] ?? 0);
    }
}
