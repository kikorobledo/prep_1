<?php

namespace Tests\Feature;

use App\Modules\Catalogos\Models\ActaEsperada;
use App\Modules\Catalogos\Models\Casilla;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Catalogos\Models\Entidad;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regla PTO/LEEME: el tipo de acta RP solo procede en casillas especiales
 * (trigger `cat_actas_esperadas_rp_solo_especiales_*` /
 * `oltp_actas_rp_solo_especiales_*`).
 */
class RpSoloCasillasEspecialesTest extends TestCase
{
    use RefreshDatabase;

    private function base(): array
    {
        Entidad::query()->create(['id' => 16, 'clave' => 'MIC', 'nombre' => 'Michoacán', 'abreviatura' => 'MIC']);

        $eleccion = Eleccion::query()->create([
            'clave' => 'DIP_LOC',
            'nombre' => 'Diputaciones locales 2027 (prueba)',
            'cargo' => 'Diputaciones locales (MR y RP)',
            'incluye_rp' => true,
            'activa' => true,
        ]);

        return ['eleccion' => $eleccion];
    }

    private function casilla(string $tipo): Casilla
    {
        return Casilla::query()->create([
            'clave_casilla' => '16'.substr(bin2hex(random_bytes(3)), 0, 7).$tipo.'0100',
            'entidad_id' => 16,
            'id_casilla' => 1,
            'tipo_casilla' => $tipo,
            'lista_nominal' => 500,
            'modalidad' => 'ordinaria',
            'ubicacion' => $tipo === 'M' ? null : 'urbana',
            'seccion_id' => null, // sin sección en la prueba (FK real requeriría cat_secciones)
        ]);
    }

    public function test_acta_esperada_rp_en_casilla_basica_es_rechazada(): void
    {
        $this->base();
        $casilla = $this->casilla('B');

        $this->expectException(QueryException::class);

        ActaEsperada::query()->create([
            'election_id' => Eleccion::where('clave', 'DIP_LOC')->value('id'),
            'casilla_id' => $casilla->id,
            'tipo_acta' => 'RP',
        ]);
    }

    public function test_acta_esperada_rp_en_casilla_especial_es_valida(): void
    {
        $this->base();
        $casilla = $this->casilla('S');

        $acta = ActaEsperada::query()->create([
            'election_id' => Eleccion::where('clave', 'DIP_LOC')->value('id'),
            'casilla_id' => $casilla->id,
            'tipo_acta' => 'RP',
        ]);

        $this->assertDatabaseHas('cat_actas_esperadas', ['id' => $acta->id, 'tipo_acta' => 'RP']);
    }

    public function test_acta_esperada_mr_en_casilla_basica_es_valida(): void
    {
        $this->base();
        $casilla = $this->casilla('B');

        $acta = ActaEsperada::query()->create([
            'election_id' => Eleccion::where('clave', 'DIP_LOC')->value('id'),
            'casilla_id' => $casilla->id,
            'tipo_acta' => 'MR',
        ]);

        $this->assertDatabaseHas('cat_actas_esperadas', ['id' => $acta->id, 'tipo_acta' => 'MR']);
    }
}
