<?php

namespace App\Modules\Catalogos\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tipo de acta (cat_tipos_acta): MR=Mayoría relativa, RP=Representación
 * proporcional (solo casillas especiales en Diputaciones).
 *
 * @property string $clave MR|RP
 * @property string $nombre
 */
class TipoActa extends Model
{
    protected $table = 'cat_tipos_acta';

    public $timestamps = false;

    protected $primaryKey = 'clave';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['clave', 'nombre'];
}
