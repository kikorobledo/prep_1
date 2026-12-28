<?php

namespace App\Modules\Catalogos\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Mapeo estado interno → valor de ESTADO_ACTA en la exportación 18.5
 * (cat_mapeo_estados_exportacion). [ABIERTO-04] Valores provisionales;
 * confirmar contra el Formato 18.5 oficial.
 *
 * @property string $estado_interno
 * @property string $valor_csv
 * @property bool $visible_publicamente
 */
class MapeoEstadoExportacion extends Model
{
    protected $table = 'cat_mapeo_estados_exportacion';

    public $timestamps = false;

    protected $primaryKey = 'estado_interno';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['estado_interno', 'valor_csv', 'visible_publicamente'];

    protected function casts(): array
    {
        return [
            'visible_publicamente' => 'boolean',
        ];
    }
}
