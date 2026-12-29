<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Models\ArchivoPublicado;
use App\Modules\Publicacion\Models\CortePublicacion;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreaUsuariosOperativos;
use Tests\TestCase;

/**
 * Operación y monitoreo (Fase 6, §4.11 — Gate 6).
 *
 * Verifica el dashboard de jornada (/backoffice/salud, permiso
 * operacion.monitoreo), el comando sistema:salud (códigos de salida 0/1/2
 * para monitoreo externo) y la verificación de hashes SHA-256
 * (prep:verificar-hashes, RD-070) con detección de corrupción.
 */
class SaludTest extends TestCase
{
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);

        Storage::fake('private');
    }

    private function usuarioUser(string $rol): User
    {
        return $this->usuarioOperativo($rol)->user;
    }

    public function test_sistema_salud_reporta_ok_y_json_valido(): void
    {
        $this->artisan('sistema:salud')
            ->expectsOutputToContain('base_de_datos')
            ->assertSuccessful();

        Artisan::call('sistema:salud', ['--json' => true]);
        $salida = Artisan::output();
        $diagnostico = json_decode($salida, true);

        $this->assertIsArray($diagnostico);
        $this->assertSame('ok', $diagnostico['estado']);
        $this->assertNotEmpty($diagnostico['checks']);
    }

    public function test_verificar_hashes_sin_objetos_concluye_sin_diferencias(): void
    {
        $this->artisan('prep:verificar-hashes')
            ->expectsOutputToContain('0 diferencia(s)')
            ->assertSuccessful();
    }

    public function test_verificar_hashes_detecta_corrupcion_de_objeto_publicado(): void
    {
        $eleccion = Eleccion::query()->where('clave', Eleccion::GUBERNATURA)->firstOrFail();

        $corte = CortePublicacion::query()->create([
            'election_id' => $eleccion->id,
            'numero_corte' => 1,
            'etiqueta' => 'SALUD-TEST',
            'fecha_hora' => now(),
            'estado' => CortePublicacion::ESTADO_PUBLICADO,
            'hash_paquete' => str_repeat('a', 64),
        ]);

        Storage::disk('private')->put('pub/prueba.zip', 'contenido-original');

        ArchivoPublicado::query()->create([
            'corte_id' => $corte->id,
            'election_id' => $eleccion->id,
            'tipo' => 'zip',
            'nombre_oficial' => 'prueba.zip',
            'ruta' => 'pub/prueba.zip',
            'hash_sha256' => hash('sha256', 'contenido-original'),
            'tamano_bytes' => 18,
        ]);

        $this->artisan('prep:verificar-hashes')->assertSuccessful();

        // Corrupción del objeto: el hash publicado ya no coincide → crítico.
        Storage::disk('private')->put('pub/prueba.zip', 'contenido-alterado');

        $this->artisan('prep:verificar-hashes')
            ->expectsOutputToContain('hash no coincide')
            ->assertFailed();
    }

    public function test_dashboard_salud_exige_permiso_operacion_monitoreo(): void
    {
        // Capturista: sin operacion.monitoreo → 403 (denegación por defecto).
        $this->actingAs($this->usuarioUser('capturista'))
            ->get('/backoffice/salud')
            ->assertForbidden();

        // DevOps/SRE: con permiso → 200 y diagnóstico visible.
        $this->actingAs($this->usuarioUser('devops_sre'))
            ->get('/backoffice/salud')
            ->assertOk()
            ->assertSee('Salud del sistema')
            ->assertSee('base_de_datos');
    }

    public function test_dashboard_muestra_tarjeta_de_salud_a_quien_monitorea(): void
    {
        $this->actingAs($this->usuarioUser('devops_sre'))
            ->get('/backoffice/dashboard')
            ->assertOk()
            ->assertSee('Salud del sistema');

        $this->actingAs($this->usuarioUser('capturista'))
            ->get('/backoffice/dashboard')
            ->assertOk()
            ->assertDontSee('Salud del sistema');
    }
}
