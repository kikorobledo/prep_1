<?php

namespace App\Modules\Identidad\Models;

use App\Models\User;
use Database\Factories\UsuarioFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Perfil operativo del usuario (tabla seg_usuarios, DER §3).
 *
 * La autenticación (credenciales, 2FA, passkeys) vive en la tabla `users` de
 * Laravel/Fortify; este perfil 1:1 concentra los datos operativos del PREP
 * (username, nombre completo, MFA, activeness) y es el que referencia el
 * dominio transaccional (capturas, validaciones, incidencias).
 * Ver docs/DESVIACIONES_MYSQL.md y DatabaseSeeder.
 *
 * @property int $id
 * @property int $user_id
 * @property string $username
 * @property string $nombre_completo
 * @property string|null $email
 * @property bool $mfa_habilitado
 * @property bool $activo
 */
class Usuario extends Model
{
    /** @use HasFactory<UsuarioFactory> */
    use HasFactory;

    protected $table = 'seg_usuarios';

    protected $fillable = [
        'user_id',
        'username',
        'nombre_completo',
        'email',
        'mfa_habilitado',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'mfa_habilitado' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Factory en ubicación clásica (no espeja el namespace del módulo).
     */
    protected static function newFactory(): UsuarioFactory
    {
        return UsuarioFactory::new();
    }

    /** @return BelongsToMany<Rol, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'seg_usuario_rol', 'usuario_id', 'rol_id');
    }

    /** @return Builder<Usuario> */
    public function activo(): Builder
    {
        return $this->where('activo', true);
    }

    public function tieneRol(string $claveRol): bool
    {
        return $this->roles->contains('clave', $claveRol);
    }

    public function tienePermiso(string $clavePermiso): bool
    {
        return $this->roles
            ->loadMissing('permisos')
            ->flatMap->permisos
            ->contains('clave', $clavePermiso);
    }
}
