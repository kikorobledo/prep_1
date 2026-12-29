<?php

namespace Tests\Feature;

use App\Modules\Actas\Models\Acta;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Publicacion\Services\PublicacionService;
use App\Modules\Simulacion\Services\SimulacionService;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\CreaUsuariosOperativos;
use Tests\TestCase;

/**
 * Cierre de publicación y pre-informe de jornada (Fase 8).
 *
 * Verifica el cierre formal: conciliación previa exigida, hashes del
 * paquete verificados, historial marcado `cerrado`, corte final publicado
 * (portal/API lo siguen sirviendo), auditoría `publicacion.cierre` y guard
 * que impide cortes nuevos tras el cierre.
 */
class CierrePublicacionTest extends TestCase
{
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);

        Storage::fake('private');

        $this->usuarioOperativo('coordinacion_operacion');
    }

    private function eleccionGub(): Eleccion
    {
        return Eleccion::query()->where('clave', Eleccion::GUBERNATURA)->firstOrFail();
    }

    public function test_cierre_archiva_historial_y_conserva_corte_final_publicado(): void
    {
        $simulacion = app(SimulacionService::class);
        $publicacion = app(PublicacionService::class);
        $eleccion = $this->eleccionGub();

        $simulacion->generarDatos($eleccion, 2, 3, 4);

        $corte1 = $simulacion->ejecutarCortePrueba($eleccion);
        $corte2 = $simulacion->ejecutarCortePrueba($eleccion);

        $resumen = $publicacion->cerrarPublicacion($eleccion);

        $this->assertSame($corte2->id, $resumen['corte_final']);
        $this->assertSame([$corte1->id], $resumen['cortes_cerrados']);
        $this->assertGreaterThan(0, $resumen['archivos_verificados']);

        // El historial queda cerrado; el corte final sigue publicado
        // (el portal/API lo sirve como resultado definitivo).
        $this->assertSame(CortePublicacion::ESTADO_CERRADO, $corte1->fresh()->estado);
        $this->assertSame(CortePublicacion::ESTADO_PUBLICADO, $corte2->fresh()->estado);

        // Auditoría append-only del cierre (RD-006).
        $this->assertDatabaseHas('seg_auditoria', [
            'accion' => 'publicacion.cierre',
            'registro_id' => $corte2->id,
        ]);

        // Guard (Fase 8): tras el cierre no se generan cortes nuevos.
        $this->expectException(RuntimeException::class);
        $publicacion->ejecutarCorte($eleccion);
    }

    public function test_cierre_exige_cortes_publicados(): void
    {
        $this->expectException(RuntimeException::class);

        app(PublicacionService::class)->cerrarPublicacion($this->eleccionGub());
    }

    public function test_comando_cierre_y_guard_en_prep_corte(): void
    {
        $simulacion = app(SimulacionService::class);
        $eleccion = $this->eleccionGub();

        $simulacion->generarDatos($eleccion, 2, 3, 4);
        $simulacion->ejecutarCortePrueba($eleccion);

        $this->artisan('prep:cierre', ['--eleccion' => 'GUB'])
            ->expectsOutputToContain('CERRADA')
            ->assertSuccessful();

        // El guard rechaza cortes nuevos vía comando (Fase 8).
        $this->artisan('prep:corte', ['--eleccion' => 'GUB', '--sync' => true])
            ->expectsOutputToContain('CERRADA')
            ->assertFailed();
    }

    public function test_informe_jornada_consolidar_metricas_y_guardar(): void
    {
        $simulacion = app(SimulacionService::class);
        $eleccion = $this->eleccionGub();

        $simulacion->generarDatos($eleccion, 2, 3, 4);
        $simulacion->ejecutarCortePrueba($eleccion);

        $exit = Artisan::call('prep:informe-jornada', ['--eleccion' => 'GUB']);

        $this->assertSame(0, $exit);

        $informe = Artisan::output();
        $this->assertStringContainsString('## GUB', $informe);
        $this->assertStringContainsString('Publicación: **ABIERTA**', $informe);
        $this->assertStringContainsString('Corte final:', $informe);
        $this->assertStringContainsString('Integridad global de hashes', $informe);

        // Con --guardar el informe queda en el disk private (evidencia RD-003).
        Artisan::call('prep:informe-jornada', ['--eleccion' => 'GUB', '--guardar' => true]);

        $archivos = Storage::disk('private')->files('informes');
        $this->assertCount(1, $archivos);
        $this->assertStringContainsString('informe_jornada_', $archivos[0]);

        // Tras el cierre, el informe refleja el estado CERRADA.
        app(PublicacionService::class)->cerrarPublicacion($eleccion);
        Artisan::call('prep:informe-jornada', ['--eleccion' => 'GUB']);
        $this->assertStringContainsString('Publicación: **CERRADA**', Artisan::output());
    }

    public function test_informe_refleja_actas_publicadas(): void
    {
        $simulacion = app(SimulacionService::class);
        $eleccion = $this->eleccionGub();

        $simulacion->generarDatos($eleccion, 2, 3, 4);
        $simulacion->ejecutarCortePrueba($eleccion);

        Artisan::call('prep:informe-jornada', ['--eleccion' => 'GUB']);
        $informe = Artisan::output();

        $publicadas = Acta::query()->where('election_id', $eleccion->id)
            ->whereIn('estado', [Acta::ESTADO_PUBLICADA, Acta::ESTADO_EMPAQUETADA, Acta::ESTADO_ARCHIVADA])
            ->count();

        $this->assertGreaterThan(0, $publicadas);
        $this->assertStringContainsString("publicadas {$publicadas}", $informe);
    }
}
