<?php

namespace Tests\Feature;

use App\Modules\Actas\Models\Acta;
use App\Modules\Actas\Services\RecepcionActaService;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\ConstruyeActas;
use Tests\Support\CreaUsuariosOperativos;
use Tests\TestCase;

/**
 * Recepción y acopio en CATD (PTO): acta del catálogo y acta fuera de
 * catálogo (D-03/CP-08), con bitácora de acopio en la cadena de custodia.
 */
class RecepcionAcopioTest extends TestCase
{
    use ConstruyeActas;
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    private RecepcionActaService $recepcion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);

        $this->recepcion = app(RecepcionActaService::class);
    }

    public function test_recibe_acta_del_catalogo(): void
    {
        $esperada = $this->actaEsperadaDemo();
        $actor = $this->usuarioOperativo('coordinacion_operacion');

        $acta = $this->recepcion->recibirEsperada($esperada, null, $actor);

        $this->assertSame(Acta::ESTADO_ACOPIADA, $acta->estado);
        $this->assertSame($esperada->id, $acta->acta_esperada_id);
        $this->assertSame('CATD', $acta->origen);
        $this->assertNotNull($acta->fecha_acopio);
        $this->assertStringStartsWith('GUB-MR-', $acta->clave_acta);
        $this->assertStringContainsString($esperada->casilla->clave_casilla, $acta->clave_acta);

        // Bitácora de acopio materializada en custodia.
        $this->assertDatabaseHas('oltp_eventos_trazabilidad', [
            'acta_id' => $acta->id,
            'evento' => 'acopio',
        ]);
    }

    public function test_recepcion_duplicada_de_la_misma_acta_esperada_se_rechaza(): void
    {
        $esperada = $this->actaEsperadaDemo();

        $this->recepcion->recibirEsperada($esperada);

        $this->expectException(ValidationException::class);

        $this->recepcion->recibirEsperada($esperada);
    }

    public function test_recibe_acta_fuera_de_catalogo(): void
    {
        $actor = $this->usuarioOperativo('coordinacion_operacion');

        $acta = $this->recepcion->recibirFueraDeCatalogo(
            electionId: $this->eleccionDemo()->id,
            tipoActa: 'MR',
            ubicacionDescriptiva: 'Casilla no catalogada, ingreso por Villa Hidalgo',
            actor: $actor,
        );

        $this->assertSame(Acta::ESTADO_FUERA_CATALOGO, $acta->estado);
        $this->assertNull($acta->acta_esperada_id);
        $this->assertNull($acta->casilla_id);
        $this->assertTrue($acta->esFueraDeCatalogo());
        $this->assertSame('Casilla no catalogada, ingreso por Villa Hidalgo', $acta->ubicacion_descriptiva['descripcion']);

        $this->assertDatabaseHas('oltp_eventos_trazabilidad', [
            'acta_id' => $acta->id,
            'evento' => 'acopio',
        ]);
    }

    public function test_la_vista_de_actas_fuera_de_catalogo_incluye_el_acta_recibida(): void
    {
        $acta = $this->recepcion->recibirFueraDeCatalogo(
            electionId: $this->eleccionDemo()->id,
            tipoActa: 'MR',
            ubicacionDescriptiva: 'Unidad no esperada en el catálogo oficial',
        );

        $fila = DB::table('v_actas_fuera_catalogo_view')
            ->where('id', $acta->id)
            ->first();

        $this->assertNotNull($fila, 'El acta fuera de catálogo debe aparecer en la vista de control.');
        $this->assertSame($acta->clave_acta, $fila->clave_acta);
    }
}
