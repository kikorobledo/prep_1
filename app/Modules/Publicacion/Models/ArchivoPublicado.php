<?php

namespace App\Modules\Publicacion\Models;

use App\Modules\Catalogos\Models\Eleccion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Archivo publicado en un corte (pub_archivos_publicados): ZIP/CSV 18.5,
 * LEEME.txt y catálogos, con nomenclatura oficial y hash SHA-256 verificable
 * (CP-11). INMUTABLE: guard del modelo + trigger de BD.
 *
 * @property int $id
 * @property int $corte_id
 * @property int $election_id
 * @property string $tipo csv_actas|csv_candidaturas|zip|leeme|catalogo_casillas
 * @property string $nombre_oficial p. ej. 20270606_2200_PREP_GUB_MICH.zip
 * @property string $ruta ruta en el disk de publicaciones (fuera del webroot)
 * @property string $hash_sha256
 * @property int $tamano_bytes
 * @property Carbon $fecha_publicacion
 */
class ArchivoPublicado extends Model
{
    protected $table = 'pub_archivos_publicados';

    public $timestamps = false;

    protected $fillable = [
        'corte_id', 'election_id', 'tipo', 'nombre_oficial',
        'ruta', 'hash_sha256', 'tamano_bytes', 'fecha_publicacion',
    ];

    protected function casts(): array
    {
        return [
            'tamano_bytes' => 'integer',
            'fecha_publicacion' => 'datetime',
        ];
    }

    /** @return BelongsTo<CortePublicacion, $this> */
    public function corte(): BelongsTo
    {
        return $this->belongsTo(CortePublicacion::class, 'corte_id');
    }

    /** @return BelongsTo<Eleccion, $this> */
    public function eleccion(): BelongsTo
    {
        return $this->belongsTo(Eleccion::class, 'election_id');
    }

    /** Los archivos publicados son inmutables: solo admiten INSERT. */
    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw new LogicException('pub_archivos_publicados es inmutable: no admite UPDATE (CP-11). Toda corrección exige un nuevo corte.');
        }

        return parent::save($options);
    }

    public function delete()
    {
        throw new LogicException('pub_archivos_publicados es inmutable: no admite DELETE (CP-11).');
    }
}
