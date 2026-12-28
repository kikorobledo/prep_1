<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Identidad\Models\Rol;
use App\Modules\Identidad\Models\Usuario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Usuario administrador inicial (solo ambientes de desarrollo/QA).
 *
 * En producción las cuentas se crean con MFA obligatorio y credenciales
 * individuales (RD-053/RD-054); esta semilla existe para arrancar el
 * backoffice en desarrollo con datos sintéticos (RD-059).
 */
class UsuarioAdminSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::query()->updateOrCreate(
            ['email' => 'admin@prep.iem.local'],
            [
                'name' => 'Administrador PREP',
                'password' => Hash::make((string) config('prep.seed_admin_password')),
                'email_verified_at' => now(),
            ],
        );

        $usuario = Usuario::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'username' => 'admin',
                'nombre_completo' => 'Administrador del Sistema PREP',
                'email' => 'admin@prep.iem.local',
                'mfa_habilitado' => false, // obligatorio en producción (RD-054); en dev se activa tras el 2FA de Fortify
                'activo' => true,
            ],
        );

        $rol = Rol::query()->where('clave', 'admin_sistema')->firstOrFail();
        $usuario->roles()->syncWithoutDetaching([$rol->id]);
    }
}
