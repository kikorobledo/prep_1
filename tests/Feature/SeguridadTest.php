<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identidad\Models\Rol;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Router;
use Tests\Support\CreaUsuariosOperativos;
use Tests\TestCase;

/**
 * Pruebas de seguridad (Fase 5, Gate 5 — baseline OWASP ASVS L2 parcial;
 * el pentest completo es Fase 6, H-10/CP-12).
 *
 * Cubre: CSRF, separación de funciones (RD-005/RD-068), MFA (RD-054),
 * perfiles inactivos (RD-057), cabeceras (RD-074), rate limiting (RD-073)
 * y errores sin filtración (RD-077).
 */
class SeguridadTest extends TestCase
{
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);
    }

    public function test_las_rutas_web_tienen_proteccion_csrf(): void
    {
        // El middleware de protección CSRF (PreventRequestForgery, sucesor de
        // VerifyCsrfToken) integra el grupo `web`: toda ruta de estado del
        // backoffice/portal queda protegida. La verificación conductual se
        // omite en PHPUnit por diseño del framework (runningUnitTests), por
        // lo que se verifica la conexión estructural del middleware.
        $grupos = app(Router::class)->getMiddlewareGroups();

        $this->assertContains(
            PreventRequestForgery::class,
            $grupos['web'],
        );
    }

    public function test_separacion_funciones_capturista_no_valida(): void
    {
        // RD-005/RD-068: quien captura no valida.
        $capturista = $this->usuarioOperativo('capturista');

        $this->actingAs($capturista->user)->get('/backoffice/validacion')->assertForbidden();
    }

    public function test_separacion_funciones_validador_no_captura(): void
    {
        $validador = $this->usuarioOperativo('validador');

        $this->actingAs($validador->user)->get('/backoffice/captura')->assertForbidden();
    }

    public function test_mfa_obligatorio_para_roles_criticos(): void
    {
        // Rol crítico SIN 2FA confirmado: redirige al segundo factor (RD-054).
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'two_factor_confirmed_at' => null,
        ]);

        $user->segUsuario()->create([
            'username' => 'op-sinmfa',
            'nombre_completo' => 'Operario sin MFA',
            'activo' => true,
        ]);

        $user->segUsuario->roles()->attach(Rol::query()->where('clave', 'capturista')->value('id'));

        $this->actingAs($user->fresh())
            ->get('/backoffice/actas')
            ->assertRedirect(route('two-factor.login'));
    }

    public function test_perfil_inactivo_es_bloqueado(): void
    {
        // RD-057: baja de personal → bloqueo inmediato.
        $usuario = $this->usuarioOperativo('capturista');
        $usuario->update(['activo' => false]);

        $this->actingAs($usuario->user)->get('/backoffice/actas')->assertForbidden();
    }

    public function test_api_publica_tiene_cabeceras_y_rate_limit(): void
    {
        $respuesta = $this->getJson('/api/v1/elecciones');

        $respuesta->assertOk();
        $respuesta->assertHeader('X-Content-Type-Options', 'nosniff'); // RD-074
        $respuesta->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $respuesta->assertHeader('X-RateLimit-Limit'); // RD-073
    }

    public function test_error_404_json_no_filtra_detalles(): void
    {
        // RD-077: con APP_DEBUG=false (obligatorio en producción/QA) el error
        // no incluye traza, rutas ni detalles internos.
        config(['app.debug' => false]);

        $respuesta = $this->getJson('/api/v1/elecciones/XXX/cortes');

        $respuesta->assertNotFound();
        $contenido = (string) $respuesta->getContent();

        $this->assertStringNotContainsString('Stack trace', $contenido);
        $this->assertStringNotContainsString('.php', $contenido);
        $this->assertStringNotContainsString('vendor/', $contenido);
    }

    public function test_ruta_inexistente_responde_404_sin_traza(): void
    {
        config(['app.debug' => false]);

        $respuesta = $this->get('/ruta-que-no-existe');

        $respuesta->assertNotFound();
        $this->assertStringNotContainsString('Stack trace', (string) $respuesta->getContent());
    }
}
