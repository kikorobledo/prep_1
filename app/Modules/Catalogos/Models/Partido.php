<?php

namespace App\Modules\Catalogos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Partido político (cat_partidos).
 *
 * @property int $id
 * @property string $clave PAN, PRI, PT, PVEM, PMC, MORENA, PRDM, PAZ, SOMOS
 * @property string $nombre
 * @property string|null $abreviatura
 */
class Partido extends Model
{
    protected $table = 'cat_partidos';

    public $timestamps = false;

    protected $fillable = ['clave', 'nombre', 'abreviatura'];

    /** @return BelongsToMany<OpcionVoto, $this> */
    public function opcionesVoto(): BelongsToMany
    {
        return $this->belongsToMany(OpcionVoto::class, 'cat_opcion_partidos', 'partido_id', 'opcion_id')
            ->withPivot('orden');
    }
}
