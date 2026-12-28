<?php

namespace App\Modules\Catalogos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Distrito electoral local (cat_distritos_locales). Michoacán: 24 distritos.
 *
 * @property int $id
 * @property int $entidad_id
 * @property int $numero ID_DISTRITO_LOCAL
 * @property string $nombre
 * @property int|null $cabecera_municipio_id
 */
class DistritoLocal extends Model
{
    protected $table = 'cat_distritos_locales';

    public $timestamps = false;

    protected $fillable = ['entidad_id', 'numero', 'nombre', 'cabecera_municipio_id'];

    /** @return BelongsTo<Entidad, $this> */
    public function entidad(): BelongsTo
    {
        return $this->belongsTo(Entidad::class, 'entidad_id');
    }

    /** @return BelongsTo<Municipio, $this> */
    public function cabecera(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'cabecera_municipio_id');
    }

    /** @return HasMany<Seccion, $this> */
    public function secciones(): HasMany
    {
        return $this->hasMany(Seccion::class, 'distrito_id');
    }

    /** @return HasMany<Casilla, $this> */
    public function casillas(): HasMany
    {
        return $this->hasMany(Casilla::class, 'distrito_id');
    }
}
