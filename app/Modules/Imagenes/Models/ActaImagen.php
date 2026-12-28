<?php

namespace App\Modules\Imagenes\Models;

use App\Modules\Actas\Models\Acta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Imagen de acta (oltp_actas_imagenes).
 *
 * [DB-05] hash SHA-256 POR IMAGEN REAL: cada acta debe tener identidad
 * individual (en el prototipo todas las imágenes de una elección compartían
 * un único hash). El hash se calcula al subir (ImagenService, Fase 2) y se
 * verifica en publicación y descarga (RD-070).
 *
 * @property int $id
 * @property int $acta_id
 * @property string $objeto_ruta ruta S3/MinIO fuera del webroot
 * @property string $hash_sha256 64 hex minúsculas
 * @property string $mime
 * @property int $tamano_bytes
 * @property int|null $ancho_px
 * @property int|null $alto_px
 * @property int|null $calidad 1..5
 * @property int $version
 * @property bool $es_principal
 * @property string $origen CATD|Casilla|PREP_Casilla
 * @property Carbon $fecha_digitalizacion
 */
class ActaImagen extends Model
{
    protected $table = 'oltp_actas_imagenes';

    public $timestamps = false;

    protected $fillable = [
        'acta_id', 'objeto_ruta', 'hash_sha256', 'mime', 'tamano_bytes',
        'ancho_px', 'alto_px', 'calidad', 'version', 'es_principal',
        'origen', 'fecha_digitalizacion',
    ];

    protected function casts(): array
    {
        return [
            'tamano_bytes' => 'integer',
            'es_principal' => 'boolean',
            'fecha_digitalizacion' => 'datetime',
        ];
    }

    /** @return BelongsTo<Acta, $this> */
    public function acta(): BelongsTo
    {
        return $this->belongsTo(Acta::class, 'acta_id');
    }
}
