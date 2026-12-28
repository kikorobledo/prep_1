<?php

namespace Tests\Feature;

use App\Modules\Actas\Models\Acta;
use App\Modules\Captura\Models\Captura;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Publicacion\Models\ResultadoAgregado;
use App\Modules\Publicacion\Services\ConciliacionService;
use App\Modules\Publicacion\Services\PublicacionService;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ConstruyeActas;
use Tests\Support\CreaUsuariosOperativos;
use Tests\TestCase;

/**
 * Conciliación interna de cortes (Gate 3, CP-07):
 *  - un corte recién generado concilia contra el recálculo desde oltp;
 *  - si se detecta una diferencia (resumen o agregados alterados), se reporta
 *    y NO se corriga automáticamente: la publicación es inmutable (CP-10) y
 *    la corrección exige un nuevo corte.
 */
class ConciliacionTest extends TestCase
{
    use ConstruyeActas;
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    private PublicacionService $publicacion;

    private ConciliacionService $conciliacion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);

        Storage::fake('private');

        $this->publicacion = app(PublicacionService::class);
        $this->conciliacion = app(ConciliacionService::class);
    }

    private function corteGub(): CortePublicacion
    {
        $eleccion = $this->eleccionDemo(Eleccion::GUBERNATURA);
        $op = $this->opcionDemo(9001, 'entidad', $eleccion->id);
        $casilla = $this->casillaDemo();

        $acta = $this->actaEnEstado(Acta::ESTADO_CONTABILIZADA, $this->actaEsperadaDemo($casilla));
        $acta->update(['contabilizada' => true]);

        Captura::query()->create([
            'acta_id' => $acta->id,
            'usuario_id' => $this->usuarioOperativo('capturista')->id,
            'intento' => 1,
            'ciega' => false,
            'datos' => ['votos' => [(string) $op->id => 10], 'no_registradas' => 0, 'nulos' => 0],
            'estado' => 'enviada',
            'fecha_hora' => now(),
        ]);

        return $this->publicacion->ejecutarCorte($eleccion);
    }

    public function test_corte_fresco_concilia(): void
    {
        $corte = $this->corteGub();

        $resultado = $this->conciliacion->conciliar($corte);

        $this->assertTrue($resultado['concilia'], var_export($resultado['diferencias'], true));
        $this->assertSame([], $resultado['diferencias']);
    }

    public function test_diferencia_en_resumen_es_reportada(): void
    {
        $corte = $this->corteGub();

        // pub_resumenes_corte NO es inmutable (es derivado): se puede recalcular.
        // Simulamos una alteración externa para verificar que la conciliación
        // la detecta.
        DB::table('pub_resumenes_corte')
            ->where('corte_id', $corte->id)
            ->update(['total_votos_c_cs' => 999]);

        $resultado = $this->conciliacion->conciliar($corte->fresh());

        $this->assertFalse($resultado['concilia']);

        $campos = array_column($resultado['diferencias'], 'campo');
        $this->assertContains('total_votos_c_cs', $campos);
    }

    public function test_diferencia_entre_agregados_y_resumen_es_reportada(): void
    {
        $corte = $this->corteGub();

        DB::table('pub_resultados_agregados')
            ->where('corte_id', $corte->id)
            ->where('tipo_control', ResultadoAgregado::CONTROL_TOTAL)
            ->update(['votos' => 12345]);

        $resultado = $this->conciliacion->conciliar($corte->fresh());

        $this->assertFalse($resultado['concilia']);

        $campos = array_column($resultado['diferencias'], 'campo');
        $this->assertContains('agregados_vs_resumen', $campos);
    }
}
