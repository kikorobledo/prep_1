<?php

namespace App\Modules\Catalogos\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tipo de casilla (cat_tipos_casilla).
 * B=Básica · C=Contigua · E=Extraordinaria · S=Especial · M=Mesa de escrutinio.
 *
 * @property string $clave
 * @property string $nombre
 */
class TipoCasilla extends Model
{
    protected $table = 'cat_tipos_casilla';

    public $timestamps = false;

    protected $primaryKey = 'clave';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['clave', 'nombre'];
}
