<?php

namespace Tests\Feature;

use App\Modules\Actas\Models\Acta;
use App\Modules\Captura\Models\Captura;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Identidad\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Reglas de captura redundante (PTO, CP-09) reforzadas por trigger de BD
 * (`oltp_capturas_reglas_*`):
 *  - intentos 2 y 3 son siempre ciegas;
 *  - un capturista no puede repetir el intento anterior.
 */
class CapturaRedundanteTest extends TestCase
{
    use RefreshDatabase;

    private function acta(): Acta
    {
        $eleccion = Eleccion::query()->create([
            'clave' => 'GUB',
            'nombre' => 'Gubernatura 2027 (prueba)',
            'cargo' => 'Gobernatura del Estado',
            'incluye_rp' => false,
            'activa' => true,
        ]);

        return Acta::query()->create([
            'election_id' => $eleccion->id,
            'tipo_acta' => 'MR',
            'clave_acta' => 'GUB-MR-160001B0100-PRUEBA',
            // Acta fuera de catálogo (sin acta esperada): el CHECK
            // ck_fuera_catalogo_coherente del DDL solo admite estado NULL con
            // estado 'esperada' o 'fuera_catalogo' (D-03).
            'estado' => Acta::ESTADO_FUERA_CATALOGO,
        ]);
    }

    public function test_primera_capture_normal(): void
    {
        $captura = Captura::query()->create([
            'acta_id' => $this->acta()->id,
            'usuario_id' => Usuario::factory()->create()->id,
            'intento' => 1,
            'ciega' => false,
            'datos' => ['votos' => ['1' => 10]],
        ]);

        $this->assertDatabaseHas('oltp_capturas', ['id' => $captura->id, 'intento' => 1]);
    }

    public function test_segunda_capture_no_ciega_es_rechazada(): void
    {
        $acta = $this->acta();
        Usuario::factory()->create();

        $this->expectException(QueryException::class);

        Captura::query()->create([
            'acta_id' => $acta->id,
            'usuario_id' => Usuario::factory()->create()->id,
            'intento' => 2,
            'ciega' => false, // violación: intentos 2 y 3 deben ser ciegas
            'datos' => ['votos' => []],
        ]);
    }

    public function test_mismo_capturista_no_puede_repetir_intento_anterior(): void
    {
        $acta = $this->acta();
        $capturista = Usuario::factory()->create();

        Captura::query()->create([
            'acta_id' => $acta->id,
            'usuario_id' => $capturista->id,
            'intento' => 1,
            'ciega' => false,
            'datos' => ['votos' => []],
        ]);

        $this->expectException(QueryException::class);

        Captura::query()->create([
            'acta_id' => $acta->id,
            'usuario_id' => $capturista->id, // violación: ceguedad PTO
            'intento' => 2,
            'ciega' => true,
            'datos' => ['votos' => []],
        ]);
    }

    public function test_segunda_capture_ciega_de_otro_capturista_es_valida(): void
    {
        $acta = $this->acta();

        Captura::query()->create([
            'acta_id' => $acta->id,
            'usuario_id' => Usuario::factory()->create()->id,
            'intento' => 1,
            'ciega' => false,
            'datos' => ['votos' => []],
        ]);

        $captura = Captura::query()->create([
            'acta_id' => $acta->id,
            'usuario_id' => Usuario::factory()->create()->id,
            'intento' => 2,
            'ciega' => true,
            'datos' => ['votos' => []],
        ]);

        $this->assertDatabaseHas('oltp_capturas', ['id' => $captura->id, 'intento' => 2, 'ciega' => true]);
    }

    public function test_no_se_permite_dos_capturas_del_mismo_intento(): void
    {
        $acta = $this->acta();
        $usuario = Usuario::factory()->create();

        Captura::query()->create([
            'acta_id' => $acta->id,
            'usuario_id' => $usuario->id,
            'intento' => 1,
            'ciega' => false,
            'datos' => ['votos' => []],
        ]);

        $this->expectException(QueryException::class);

        Captura::query()->create([
            'acta_id' => $acta->id,
            'usuario_id' => Usuario::factory()->create()->id,
            'intento' => 1, // violación: UNIQUE (acta_id, intento)
            'ciega' => false,
            'datos' => ['votos' => []],
        ]);
    }
}
