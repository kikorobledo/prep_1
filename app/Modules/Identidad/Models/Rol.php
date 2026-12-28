<?php

namespace App\Modules\Identidad\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Rol operativo (tabla seg_roles, DER §3).
 *
 * Separación de funciones (plan §7): quien captura no valida; quien valida no
 * publica sin autorización de coordinación. Los roles del seed son los del DDL
 * v0.1 §8; los permisos se aplican por policy/gate en la capa de aplicación.
 *
 * @property int $id
 * @property string $clave
 * @property string $nombre
 */
class Rol extends Model
{
    protected $table = 'seg_roles';

    public $timestamps = false;

    protected $fillable = ['clave', 'nombre'];

    /** @return BelongsToMany<Permiso, $this> */
    public function permisos(): BelongsToMany
    {
        return $this->belongsToMany(Permiso::class, 'seg_rol_permiso', 'rol_id', 'permiso_id');
    }

    /** @return BelongsToMany<Usuario, $this> */
    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(Usuario::class, 'seg_usuario_rol', 'rol_id', 'usuario_id');
    }
}
