<?php

namespace Tests\Feature;

use App\Modules\Catalogos\Models\Municipio;
use App\Modules\Catalogos\Services\CoberturaService;
use Database\Seeders\CatalogosMaestrosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Control de cobertura territorial (D-09, H-02/DB-01): las vistas
 * v_municipios_sin_casillas y v_cobertura_territorial son el gate previo a
 * publicación. Usa fixtures SINTÉTICOS.
 */
class CoberturaServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogosMaestrosSeeder::class);

        // Cadena completa con fixtures sintéticos (las casillas referencian
        // distritos y secciones del mismo paquete).
        foreach ([
            ['municipios', 'municipios_sinteticos.csv'],
            ['distritos', 'distritos_sinteticos.csv'],
            ['secciones', 'secciones_sinteticos.csv'],
            ['casillas', 'casillas_sinteticas.csv'],
        ] as [$recurso, $archivo]) {
            $this->artisan('catalog:import', [
                'recurso' => $recurso,
                'archivo' => database_path("../tests/Fixtures/csv/{$archivo}"),
            ])->assertExitCode(0);
        }
    }

    public function test_detecta_municipios_sin_casillas(): void
    {
        $service = app(CoberturaService::class);

        $sinCasillas = $service->municipiosSinCasillas();

        // 20 municipios sintéticos; las casillas de prueba cubren 5 municipios.
        $this->assertSame(15, $sinCasillas->count());
        $this->assertFalse($service->esConsistente());
    }

    public function test_cobertura_por_municipio(): void
    {
        $service = app(CoberturaService::class);
        $cobertura = $service->cobertura();

        $this->assertSame(20, $cobertura->count());

        $conCasillas = $cobertura->where('casillas', '>', 0);
        $this->assertSame(5, $conCasillas->count());
    }

    public function test_cobertura_consistente_cuando_todos_los_municipios_tienen_casillas(): void
    {
        // Inserta casillas para los municipios restantes (datos sintéticos).
        DB::table('cat_casillas')->insert(
            collect(range(6, 20))->map(fn (int $num): array => [
                'clave_casilla' => sprintf('16%03dB0100', $num),
                'entidad_id' => 16,
                'distrito_id' => null,
                'municipio_id' => Municipio::where('numero', $num)->value('id'),
                'seccion_id' => null,
                'id_casilla' => $num,
                'tipo_casilla' => 'B',
                'ext_contigua' => null,
                'ubicacion' => 'urbana',
                'lista_nominal' => 800,
                'modalidad' => 'ordinaria',
                'estatus' => 'activa',
            ])->all()
        );

        $service = app(CoberturaService::class);

        $this->assertTrue($service->esConsistente());
        $this->assertSame(0, $service->municipiosSinCasillas()->count());
    }
}
