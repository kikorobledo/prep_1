<?php

namespace Tests\Feature;

use App\Modules\Catalogos\Models\Casilla;
use App\Modules\Catalogos\Models\Municipio;
use Database\Seeders\CatalogosMaestrosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Importador de catálogos CSV (`catalog:import`, Fase 1).
 *
 * Usa fixtures SINTÉTICOS (RD-059): 20 municipios de prueba, no el catálogo
 * oficial de 113. Valida: carga completa, idempotencia (upsert), dry-run sin
 * escritura y atomicidad ante filas inválidas (RD-011).
 */
class ImportarCatalogosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogosMaestrosSeeder::class);
    }

    private function fixture(string $nombre): string
    {
        return database_path("../tests/Fixtures/csv/{$nombre}");
    }

    public function test_importa_municipios(): void
    {
        $this->artisan('catalog:import', ['recurso' => 'municipios', 'archivo' => $this->fixture('municipios_sinteticos.csv')])
            ->assertExitCode(0);

        $this->assertSame(20, Municipio::query()->count());
        $this->assertDatabaseHas('cat_municipios', ['entidad_id' => 16, 'numero' => 16, 'nombre' => 'Cherán']);
    }

    public function test_reimportar_es_idempotente(): void
    {
        $this->artisan('catalog:import', ['recurso' => 'municipios', 'archivo' => $this->fixture('municipios_sinteticos.csv')])
            ->assertExitCode(0);
        $this->artisan('catalog:import', ['recurso' => 'municipios', 'archivo' => $this->fixture('municipios_sinteticos.csv')])
            ->assertExitCode(0);

        $this->assertSame(20, Municipio::query()->count());
    }

    public function test_dry_run_no_escribe(): void
    {
        $this->artisan('catalog:import', [
            'recurso' => 'municipios',
            'archivo' => $this->fixture('municipios_sinteticos.csv'),
            '--dry-run' => true,
        ])->assertExitCode(0);

        $this->assertSame(0, Municipio::query()->count());
    }

    public function test_cadena_completa_municipios_distritos_secciones_casillas(): void
    {
        foreach ([
            ['municipios', 'municipios_sinteticos.csv'],
            ['distritos', 'distritos_sinteticos.csv'],
            ['secciones', 'secciones_sinteticos.csv'],
            ['casillas', 'casillas_sinteticas.csv'],
        ] as [$recurso, $archivo]) {
            $this->artisan('catalog:import', ['recurso' => $recurso, 'archivo' => $this->fixture($archivo)])
                ->assertExitCode(0);
        }

        $this->assertSame(6, Casilla::query()->count());
        $this->assertDatabaseHas('cat_casillas', [
            'clave_casilla' => '160004M0100',
            'tipo_casilla' => 'M',
            'modalidad' => 'anticipado',
        ]);
    }

    public function test_fila_invalida_revierte_toda_la_importacion(): void
    {
        $csv = tempnam(sys_get_temp_dir(), 'prep_test_').'.csv';
        file_put_contents($csv, "numero,clave,nombre\n1,01,Valido\n-5,02,Invalido\n");

        try {
            $this->artisan('catalog:import', ['recurso' => 'municipios', 'archivo' => $csv])
                ->assertExitCode(1);

            // Atomicidad: la fila válida NO debe haber quedado escrita.
            $this->assertSame(0, Municipio::query()->count());
        } finally {
            @unlink($csv);
        }
    }

    public function test_casilla_contigua_sin_extension_es_rechazada(): void
    {
        // Importa municipios y luego una casilla C sin ext_contigua.
        $this->artisan('catalog:import', ['recurso' => 'municipios', 'archivo' => $this->fixture('municipios_sinteticos.csv')])
            ->assertExitCode(0);

        $csv = tempnam(sys_get_temp_dir(), 'prep_test_').'.csv';
        file_put_contents($csv, "clave_casilla,id_casilla,tipo_casilla,numero_municipio,lista_nominal\n160099C0100,99,C,1,700\n");

        try {
            $this->artisan('catalog:import', ['recurso' => 'casillas', 'archivo' => $csv])
                ->assertExitCode(1);

            $this->assertSame(0, Casilla::query()->count());
        } finally {
            @unlink($csv);
        }
    }

    public function test_recurso_desconocido_falla(): void
    {
        $this->artisan('catalog:import', ['recurso' => 'electores', 'archivo' => $this->fixture('municipios_sinteticos.csv')])
            ->assertExitCode(1);
    }
}
