<?php

namespace App\Modules\Catalogos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Opción de voto por elección y territorio (cat_opciones_voto).
 *
 * NO_REGISTRADAS y NULOS no son opciones: son campos fijos del acta (D-12).
 * La composición opción↔partido (coaliciones y candidaturas comunes) vive en
 * cat_opcion_partidos (auditoría §10.5).
 *
 * @property int $id
 * @property int $election_id
 * @property int $id_candidatura ID_CANDIDATURA del CSV
 * @property string $tipo partido|coalicion|comun|independiente
 * @property string $nivel entidad|distrito|municipio|seccion|casilla
 * @property int|null $id_distrito
 * @property int|null $id_municipio
 * @property string $nombre
 */
class OpcionVoto extends Model
{
    protected $table = 'cat_opciones_voto';

    public $timestamps = false;

    protected $fillable = [
        'election_id', 'id_candidatura', 'tipo', 'nivel',
        'id_distrito', 'id_municipio', 'nombre',
    ];

    /** @return BelongsTo<Eleccion, $this> */
    public function eleccion(): BelongsTo
    {
        return $this->belongsTo(Eleccion::class, 'election_id');
    }

    /** @return BelongsTo<DistritoLocal, $this> */
    public function distrito(): BelongsTo
    {
        return $this->belongsTo(DistritoLocal::class, 'id_distrito');
    }

    /** @return BelongsTo<Municipio, $this> */
    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'id_municipio');
    }

    /** @return BelongsToMany<Partido, $this> */
    public function partidos(): BelongsToMany
    {
        return $this->belongsToMany(Partido::class, 'cat_opcion_partidos', 'opcion_id', 'partido_id')
            ->withPivot('orden');
    }
}
