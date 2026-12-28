<?php

namespace App\Modules\ApiPublica\Http\Controllers\V1;

use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Models\ArchivoPublicado;
use App\Modules\Publicacion\Models\CortePublicacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * API pública v1 — descargas del paquete 18.5 (ZIP/CSV/LEEME).
 *
 * Lista los archivos de cortes publicados y sirve la descarga verificando el
 * hash SHA-256 publicado antes de transmitirla (CP-11/RD-070). El disco de
 * publicaciones vive fuera del webroot.
 */
class DescargaController
{
    /**
     * GET /api/v1/elecciones/{clave}/descargas
     */
    public function index(string $clave): JsonResponse
    {
        $eleccion = Eleccion::query()->where('clave', $clave)->first();

        abort_if($eleccion === null, 404, 'Elección no encontrada.');

        $archivos = ArchivoPublicado::query()
            ->where('election_id', $eleccion->id)
            ->whereHas('corte', fn ($q) => $q->where('estado', CortePublicacion::ESTADO_PUBLICADO))
            ->orderByDesc('corte_id')
            ->get();

        return response()->json([
            'data' => $archivos->map(fn (ArchivoPublicado $a): array => [
                'id' => $a->id,
                'corte_id' => $a->corte_id,
                'tipo' => $a->tipo,
                'nombre_oficial' => $a->nombre_oficial,
                'hash_sha256' => $a->hash_sha256,
                'tamano_bytes' => $a->tamano_bytes,
                'fecha_publicacion' => $a->fecha_publicacion->toIso8601String(),
                'descarga' => url("/api/v1/descargas/{$a->id}"),
            ])->all(),
        ]);
    }

    /**
     * GET /api/v1/descargas/{archivo}
     */
    public function descargar(int $archivo): Response
    {
        $registro = ArchivoPublicado::query()
            ->where('id', $archivo)
            ->whereHas('corte', fn ($q) => $q->where('estado', CortePublicacion::ESTADO_PUBLICADO))
            ->first();

        abort_if($registro === null, 404, 'Archivo no disponible.');

        $disk = Storage::disk((string) config('prep.publicacion.disk', 'private'));

        abort_unless($disk->exists($registro->ruta), 404, 'Objeto no disponible en almacenamiento.');

        $contenido = $disk->get($registro->ruta);

        // Verificación de integridad antes de difundir (RD-070/CP-11).
        abort_if($contenido === null || hash('sha256', $contenido) !== $registro->hash_sha256, 500, 'Hash del archivo no coincide con el publicado.');

        return response($contenido, 200, [
            'Content-Type' => $this->mimeTipo($registro),
            'Content-Disposition' => 'attachment; filename="'.$registro->nombre_oficial.'"',
            'X-Archivo-Hash' => $registro->hash_sha256,
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    private function mimeTipo(ArchivoPublicado $archivo): string
    {
        return match ($archivo->tipo) {
            'zip' => 'application/zip',
            'csv_actas', 'csv_candidaturas' => 'text/csv; charset=utf-8',
            'leeme' => 'text/plain; charset=utf-8',
            default => 'application/octet-stream',
        };
    }
}
