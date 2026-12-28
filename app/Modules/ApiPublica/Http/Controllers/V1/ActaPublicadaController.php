<?php

namespace App\Modules\ApiPublica\Http\Controllers\V1;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Models\ActaPublicada;
use App\Modules\Publicacion\Models\CortePublicacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * API pública v1 — detalle e imagen de actas publicadas.
 *
 * Lee EXCLUSIVAMENTE de pub: el detalle es el snapshot congelado (estructura
 * 18.5) con su hash SHA-256. La búsqueda por clave de acta usa la ruta JSON
 * del snapshot (CLAVE_ACTA); la imagen se sirve desde la ruta de objeto
 * congelada en el snapshot, verificando su hash antes de transmitirla (RD-070,
 * CP-10: nada se recalcula contra oltp en tiempo de lectura).
 */
class ActaPublicadaController
{
    /**
     * GET /api/v1/elecciones/{clave}/actas/{claveActa}
     */
    public function show(string $clave, string $claveActa): JsonResponse
    {
        $publicada = $this->buscar($clave, $claveActa);

        abort_if($publicada === null, 404, 'Acta no publicada en ningún corte.');

        return response()->json(['data' => [
            'clave_acta' => $publicada->datos_snapshot['CLAVE_ACTA'],
            'corte_id' => $publicada->corte_id,
            'hash_snapshot' => $publicada->hash_snapshot,
            'imagen_hash' => $publicada->imagen_hash,
            'snapshot' => $publicada->datos_snapshot,
        ]]);
    }

    /**
     * GET /api/v1/elecciones/{clave}/actas/{claveActa}/imagen
     */
    public function imagen(string $clave, string $claveActa): Response
    {
        $publicada = $this->buscar($clave, $claveActa);

        abort_if($publicada === null, 404, 'Acta no publicada en ningún corte.');

        $ruta = $publicada->datos_snapshot['IMAGEN_RUTA'] ?? null;

        abort_if(! is_string($ruta) || $ruta === '', 404, 'El acta publicada no tiene imagen.');

        $disk = Storage::disk('private');

        abort_unless($disk->exists($ruta), 404, 'Objeto de imagen no disponible.');

        // Verificación de integridad antes de difundir (RD-070/CP-11).
        $contenido = $disk->get($ruta);
        abort_if($contenido === null || hash('sha256', $contenido) !== $publicada->imagen_hash, 500, 'Hash de imagen no coincide con el snapshot.');

        return response($contenido, 200, [
            'Content-Type' => $disk->mimeType($ruta) ?: 'application/octet-stream',
            'X-Imagen-Hash' => (string) $publicada->imagen_hash,
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    private function buscar(string $clave, string $claveActa): ?ActaPublicada
    {
        $eleccion = Eleccion::query()->where('clave', $clave)->first();

        abort_if($eleccion === null, 404, 'Elección no encontrada.');

        return ActaPublicada::query()
            ->where('election_id', $eleccion->id)
            ->where('datos_snapshot->CLAVE_ACTA', $claveActa)
            ->whereHas('corte', fn ($q) => $q->where('estado', CortePublicacion::ESTADO_PUBLICADO))
            ->latest('id')
            ->first();
    }
}
