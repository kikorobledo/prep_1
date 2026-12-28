<?php

namespace App\Modules\Catalogos\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Modalidad de votación (cat_modalidades). [ABIERTO-04] Valores provisionales
 * según LEEME/auditoría; confirmar con el RE/PTO oficial.
 *
 * Las modalidades anticipado/extranjero/preventiva pueden tener mesas sin
 * sección ni ubicación urbana-no urbana.
 *
 * @property string $clave ordinaria|anticipado|extranjero|preventiva
 * @property string $nombre
 * @property bool $requiere_seccion
 * @property bool $requiere_ubicacion
 * @property string|null $descripcion
 */
class Modalidad extends Model
{
    protected $table = 'cat_modalidades';

    public $timestamps = false;

    protected $primaryKey = 'clave';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['clave', 'nombre', 'requiere_seccion', 'requiere_ubicacion', 'descripcion'];

    protected function casts(): array
    {
        return [
            'requiere_seccion' => 'boolean',
            'requiere_ubicacion' => 'boolean',
        ];
    }
}
