<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Identidad\Models\Rol;
use App\Modules\Identidad\Models\Usuario;
use Illuminate\Support\Str;

/**
 * Crea usuarios operativos con rol y 2FA confirmado (el middleware `mfa`
 * exige segundo factor a roles críticos — RD-054).
 */
trait CreaUsuariosOperativos
{
    protected function usuarioOperativo(string $rolClave, array $atributos = []): Usuario
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'two_factor_confirmed_at' => now(),
            ...$atributos,
        ]);

        $usuario = $user->segUsuario()->create([
            'username' => 'op-'.Str::lower(Str::random(12)),
            'nombre_completo' => 'Operario '.$rolClave,
            'activo' => true,
        ]);

        $rol = Rol::query()->where('clave', $rolClave)->firstOrFail();
        $usuario->roles()->attach($rol->id);

        return $usuario->fresh()->load('roles.permisos');
    }
}
