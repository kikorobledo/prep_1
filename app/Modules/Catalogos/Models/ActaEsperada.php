<?php

namespace App\Modules\Catalogos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Acta esperada (cat_actas_esperadas): casilla × elección × tipo MR/RP.
 * Es el universo de ACTAS_ESPERADAS del resumen 18.5.
 *
 * Regla PTO/LEEME (trigger `*_rp_solo_especiales`): el tipo RP solo procede en
 * casillas especiales.
 *
 * @property int $id
 * @property int $election_id
 * @property int $casilla_id
 * @property string $tipo_acta MR|RP
 */
class ActaEsperada extends Model
{
    protected $table = 'cat_actas_esperadas';

    public $timestamps = false;

    protected $fillable = ['election_id', 'casilla_id', 'tipo_acta'];

    /** @return BelongsTo<Eleccion, $this> */
    public function eleccion(): BelongsTo
    {
        return $this->belongsTo(Eleccion::class, 'election_id');
    }

    /** @return BelongsTo<Casilla, $this> */
    public function casilla(): BelongsTo
    {
        return $this->belongsTo(Casilla::class, 'casilla_id');
    }
}
