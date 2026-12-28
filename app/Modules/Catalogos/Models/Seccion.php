<?php

namespace App\Modules\Catalogos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Sección electoral (cat_secciones). Las mesas especiales pueden no tener
 * sección (seccion_id NULL en cat_casillas).
 *
 * @property int $id
 * @property int $entidad_id
 * @property int|null $distrito_id
 * @property int|null $municipio_id
 * @property int $numero
 */
class Seccion extends Model
{
    protected $table = 'cat_secciones';

    public $timestamps = false;

    protected $fillable = ['entidad_id', 'distrito_id', 'municipio_id', 'numero'];

    /** @return BelongsTo<Entidad, $this> */
    public function entidad(): BelongsTo
    {
        return $this->belongsTo(Entidad::class, 'entidad_id');
    }

    /** @return BelongsTo<DistritoLocal, $this> */
    public function distrito(): BelongsTo
    {
        return $this->belongsTo(DistritoLocal::class, 'distrito_id');
    }

    /** @return BelongsTo<Municipio, $this> */
    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'municipio_id');
    }

    /** @return HasMany<Casilla, $this> */
    public function casillas(): HasMany
    {
        return $this->hasMany(Casilla::class, 'seccion_id');
    }
}
