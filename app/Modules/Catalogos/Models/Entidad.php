<?php

namespace App\Modules\Catalogos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Entidad federativa (cat_entidades). Michoacán = ID 16 (Formato 18.10).
 *
 * @property int $id
 * @property string $clave
 * @property string $nombre
 * @property string $abreviatura
 */
class Entidad extends Model
{
    public $incrementing = false;

    protected $keyType = 'int';

    protected $table = 'cat_entidades';

    public $timestamps = false;

    protected $fillable = ['id', 'clave', 'nombre', 'abreviatura'];

    /** @return HasMany<Municipio, $this> */
    public function municipios(): HasMany
    {
        return $this->hasMany(Municipio::class, 'entidad_id');
    }

    /** @return HasMany<DistritoLocal, $this> */
    public function distritos(): HasMany
    {
        return $this->hasMany(DistritoLocal::class, 'entidad_id');
    }

    /** @return HasMany<Casilla, $this> */
    public function casillas(): HasMany
    {
        return $this->hasMany(Casilla::class, 'entidad_id');
    }
}
