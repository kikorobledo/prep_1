<?php

namespace App\Modules\Imagenes\Services;

use App\Modules\Actas\Models\Acta;
use App\Modules\Actas\Services\ActaStateMachine;
use App\Modules\Auditoria\Services\CustodiaService;
use App\Modules\Identidad\Models\Usuario;
use App\Modules\Imagenes\Exceptions\ImagenNoValidaException;
use App\Modules\Imagenes\Models\ActaImagen;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Imágenes de acta (Fase 2, módulo Imágenes).
 *
 * - Hash SHA-256 POR IMAGEN REAL (DB-05/RD-070): cada acta tiene identidad
 *   individual; en el prototipo todas las imágenes de una elección compartían
 *   un único hash.
 * - Almacenamiento fuera del webroot (RD-015): disk `private` de Laravel
 *   (storage/app/private). En producción: S3/MinIO con el mismo contrato.
 * - Validación de carga: MIME real (finfo, no extensión), tamaño máximo.
 * - Versionado: (acta_id, version) UNIQUE; la primera versión es principal.
 * - Al registrar la imagen el acta transita `acopiada → digitalizada`.
 */
class ImagenService
{
    public function __construct(
        private readonly CustodiaService $custodia,
        private readonly ActaStateMachine $machine,
    ) {}

    /**
     * Registra una nueva imagen (versión siguiente) para un acta desde un
     * archivo subido (backoffice CATD).
     *
     * @throws ImagenNoValidaException
     */
    public function registrar(
        Acta $acta,
        UploadedFile $archivo,
        string $origen = 'CATD',
        ?int $calidad = null,
        ?Usuario $actor = null,
    ): ActaImagen {
        if (! $archivo->isValid()) {
            throw ImagenNoValidaException::archivoIlegible();
        }

        $contenido = file_get_contents($archivo->getRealPath());

        if ($contenido === false) {
            throw ImagenNoValidaException::archivoIlegible();
        }

        return $this->registrarContenido($acta, $contenido, $origen, $calidad, $actor);
    }

    /**
     * Registra una imagen desde contenido crudo (ingesta PREP Casilla/CRID,
     * Fase 5): MIME real verificado con finfo sobre los bytes —nunca el
     * declarado por el cliente—, tamaño máximo e integridad SHA-256 del
     * objeto almacenado (RD-011/RD-015/RD-070).
     *
     * @throws ImagenNoValidaException
     */
    public function registrarContenido(
        Acta $acta,
        string $contenido,
        string $origen = 'CATD',
        ?int $calidad = null,
        ?Usuario $actor = null,
    ): ActaImagen {
        $mimeReal = $this->validarContenido($contenido);

        $hash = hash('sha256', $contenido);
        $extension = $this->extensionPorMime($mimeReal);
        $version = ((int) ActaImagen::query()->where('acta_id', $acta->id)->max('version')) + 1;

        // Ruta fuera del webroot: storage/app/private/actas/{acta}/{hash}_v{version}.{ext}
        $ruta = sprintf('actas/%d/%s_v%d.%s', $acta->id, $hash, $version, $extension);

        Storage::disk('private')->put($ruta, $contenido);

        $imagen = ActaImagen::query()->create([
            'acta_id' => $acta->id,
            'objeto_ruta' => $ruta,
            'hash_sha256' => $hash,
            'mime' => $mimeReal,
            'tamano_bytes' => strlen($contenido),
            'version' => $version,
            'es_principal' => $version === 1,
            'origen' => $origen,
            'calidad' => $calidad,
            'fecha_digitalizacion' => now(),
        ]);

        // Cadena de custodia: digitalización del acta.
        $this->custodia->registrar(
            evento: 'digitalizacion',
            actaId: $acta->id,
            imagenId: $imagen->id,
            actor: $actor,
            detalle: [
                'hash_sha256' => $hash,
                'version' => $version,
                'origen' => $origen,
                'mime' => $imagen->mime,
                'tamano_bytes' => $imagen->tamano_bytes,
            ],
        );

        // El acta acopiada pasa a digitalizada (primera imagen registrada).
        if ($acta->estado === Acta::ESTADO_ACOPIADA) {
            $this->machine->transicionar($acta, Acta::ESTADO_DIGITALIZADA, $actor, [
                'motivo' => 'imagen_registrada',
                'imagen_id' => $imagen->id,
            ]);
        }

        return $imagen;
    }

    /**
     * Verifica la integridad de una imagen: recalcula el SHA-256 del objeto
     * almacenado y lo compara con el hash registrado (RD-070/CP-10).
     */
    public function verificar(ActaImagen $imagen): bool
    {
        $disk = Storage::disk('private');

        if (! $disk->exists($imagen->objeto_ruta)) {
            return false;
        }

        $contenido = $disk->get($imagen->objeto_ruta);

        return $contenido !== null && hash_equals($imagen->hash_sha256, hash('sha256', $contenido));
    }

    /**
     * Ruta absoluta del objeto almacenado (para el visor controlado por rol).
     */
    public function rutaAbsoluta(ActaImagen $imagen): string
    {
        $ruta = Storage::disk('private')->path($imagen->objeto_ruta);

        if (! is_file($ruta)) {
            throw new RuntimeException(sprintf('Objeto de imagen inexistente: %s', $imagen->objeto_ruta));
        }

        return $ruta;
    }

    /**
     * Validación de carga segura (RD-015/RD-011): MIME real vía finfo sobre
     * los bytes (nunca la extensión ni el tipo declarado por el cliente) y
     * tamaño máximo. Devuelve el MIME real verificado.
     *
     * @throws ImagenNoValidaException
     */
    private function validarContenido(string $contenido): string
    {
        $mimesPermitidos = (array) config('prep.imagenes_actas.mimes_permitidos', [
            'image/png',
            'image/jpeg',
            'image/tiff',
        ]);

        $maxBytes = (int) config('prep.imagenes_actas.max_bytes', 20 * 1024 * 1024);

        if ($contenido === '') {
            throw ImagenNoValidaException::archivoIlegible();
        }

        // MIME real vía finfo sobre el contenido (nunca la extensión ni el tipo
        // declarado por el cliente).
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeReal = (string) $finfo->buffer($contenido);

        if (! in_array($mimeReal, $mimesPermitidos, true)) {
            throw ImagenNoValidaException::mimeNoPermitido($mimeReal);
        }

        $tamano = strlen($contenido);

        if ($tamano > $maxBytes) {
            throw ImagenNoValidaException::tamanoExcedido($tamano, $maxBytes);
        }

        return $mimeReal;
    }

    private function extensionPorMime(string $mime): string
    {
        return match ($mime) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/tiff' => 'tiff',
            default => Str::afterLast($mime, '/'),
        };
    }
}
