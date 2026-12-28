<?php

namespace App\Modules\Catalogos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Municipio (cat_municipios). Michoacán: 113 municipios (ID 1..113).
 *
 * [ABIERTO-01/H-02/DB-01] La cobertura debe ser COMPLETA (incluye CHERÁN ID 24)
 * y validarse con CoberturaService antes de cualquier publicación.
 *
 * @property int $id
 * @property int $entidad_id
 * @property int $numero ID_MUNICIPIO oficial
 * @property string|null $clave
 * @property string $nombre
 */
class Municipio extends Model
{
    protected $table = 'cat_municipios';

    public $timestamps = false;

    protected $fillable = ['entidad_id', 'numero', 'clave', 'nombre'];

    /** @return BelongsTo<Entidad, $this> */
    public function entidad(): BelongsTo
    {
        return $this->belongsTo(Entidad::class, 'entidad_id');
    }

    /** @return HasMany<Casilla, $this> */
    public function casillas(): HasMany
    {
        return $this->hasMany(Casilla::class, 'municipio_id');
    }
}
