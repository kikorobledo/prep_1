<?php

namespace App\Modules\Identidad\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Permiso de sistema (tabla seg_permisos, DER §3).
 *
 * Convención de claves: `<recurso>.<accion>` (p. ej. `catalogos.gestionar`,
 * `captura.ejecutar`). Los permisos se agrupan en roles; nunca se asignan
 * directamente a usuarios (separación de funciones, RD-005).
 *
 * @property int $id
 * @property string $clave
 * @property string|null $descripcion
 */
class Permiso extends Model
{
    protected $table = 'seg_permisos';

    public $timestamps = false;

    protected $fillable = ['clave', 'descripcion'];

    /** @return BelongsToMany<Rol, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'seg_rol_permiso', 'permiso_id', 'rol_id');
    }
}
