<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuarioAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Acceso al backoffice (Fase 1): autenticación obligatoria y MFA para roles
 * críticos (RD-054/RD-067, middleware `mfa`).
 */
class BackofficeAccesoTest extends TestCase
{
    use RefreshDatabase;

    public function test_invitado_es_redirigido_al_login(): void
    {
        $this->get('/backoffice/dashboard')->assertRedirect(route('login'));
    }

    public function test_admin_sin_mfa_es_redirigido_al_segundo_factor(): void
    {
        $this->seed([
            CatalogosMaestrosSeeder::class,
            RolesPermisosSeeder::class,
            UsuarioAdminSeeder::class,
        ]);

        $admin = User::where('email', 'admin@prep.iem.local')->firstOrFail();

        $this->assertNull($admin->two_factor_confirmed_at);

        $this->actingAs($admin)
            ->get('/backoffice/dashboard')
            ->assertRedirect(Route::has('two-factor.login') ? route('two-factor.login') : '/');
    }

    public function test_admin_con_mfa_confirms_accede_al_backoffice(): void
    {
        $this->seed([
            CatalogosMaestrosSeeder::class,
            RolesPermisosSeeder::class,
            UsuarioAdminSeeder::class,
        ]);

        $admin = User::where('email', 'admin@prep.iem.local')->firstOrFail();
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();

        $this->actingAs($admin)
            ->get('/backoffice/dashboard')
            ->assertOk();

        $this->actingAs($admin)
            ->get('/backoffice/catalogos/cobertura')
            ->assertOk();
    }

    public function test_usuario_inactivo_es_bloqueado(): void
    {
        $this->seed(CatalogosMaestrosSeeder::class);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->segUsuario()->create([
            'username' => 'baja-test',
            'nombre_completo' => 'Usuario de Prueba',
            'activo' => false,
        ]);

        $this->actingAs($user->fresh()->load('segUsuario.roles'))
            ->get('/backoffice/dashboard')
            ->assertForbidden();
    }
}
