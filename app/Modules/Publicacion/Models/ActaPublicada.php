<?php

namespace App\Modules\Publicacion\Models;

use App\Modules\Actas\Models\Acta;
use App\Modules\Catalogos\Models\Eleccion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Snapshot inmutable de acta publicada (pub_actas_publicadas).
 *
 * Copia congelada del acta tal como se publicó (estructura 18.5) con su hash
 * SHA-256. INMUTABLE (PTO: "una vez realizado lo anterior no se podrá modificar
 * la información"; CP-10): cualquier corrección posterior exige un nuevo corte
 * versionado. Enforcement doble: guard del modelo + trigger de BD.
 *
 * @property int $id
 * @property int $corte_id
 * @property int $acta_id
 * @property int $election_id
 * @property array<string, mixed> $datos_snapshot
 * @property string $hash_snapshot
 * @property string|null $imagen_hash
 */
class ActaPublicada extends Model
{
    protected $table = 'pub_actas_publicadas';

    public $timestamps = false;

    protected $fillable = ['corte_id', 'acta_id', 'election_id', 'datos_snapshot', 'hash_snapshot', 'imagen_hash'];

    protected function casts(): array
    {
        return [
            'datos_snapshot' => 'array',
        ];
    }

    /** @return BelongsTo<CortePublicacion, $this> */
    public function corte(): BelongsTo
    {
        return $this->belongsTo(CortePublicacion::class, 'corte_id');
    }

    /** @return BelongsTo<Acta, $this> */
    public function acta(): BelongsTo
    {
        return $this->belongsTo(Acta::class, 'acta_id');
    }

    /** @return BelongsTo<Eleccion, $this> */
    public function eleccion(): BelongsTo
    {
        return $this->belongsTo(Eleccion::class, 'election_id');
    }

    /** El snapshot publicado es inmutable: solo admiten INSERT. */
    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw new LogicException('pub_actas_publicadas es inmutable: no admite UPDATE (publicación inmutable, CP-10). Toda corrección exige un nuevo corte.');
        }

        return parent::save($options);
    }

    public function delete()
    {
        throw new LogicException('pub_actas_publicadas es inmutable: no admite DELETE (publicación inmutable, CP-10).');
    }
}
