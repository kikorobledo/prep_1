<?php

namespace Tests\Feature;

use App\Modules\Actas\Models\Acta;
use App\Modules\Auditoria\Models\EventoTrazabilidad;
use App\Modules\Captura\Models\Captura;
use App\Modules\Captura\Models\Comparacion;
use App\Modules\Validacion\Exceptions\ValidacionNoPermitidaException;
use App\Modules\Validacion\Models\Validacion;
use App\Modules\Validacion\Services\ContabilizacionService;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ConstruyeActas;
use Tests\Support\CreaUsuariosOperativos;
use Tests\TestCase;

/**
 * Contabilización (CP-08) y validación de discrepancias:
 *  - reglas "Excede lista nominal" y "Todos ilegibles y/o sin dato";
 *  - actas no contabilizadas: se publican pero no suman;
 *  - autorización excepcional de coordinación para contabilizar tras
 *    discrepancia;
 *  - la validación NUNCA altera el contenido del acta (capturas).
 */
class ContabilizacionValidacionTest extends TestCase
{
    use ConstruyeActas;
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    private ContabilizacionService $contabilizacion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);

        $this->contabilizacion = app(ContabilizacionService::class);
    }

    /**
     * @param  array<string, int>  $votos
     */
    private function capturaDe(Acta $acta, array $votos, int $intento = 1): Captura
    {
        return Captura::query()->create([
            'acta_id' => $acta->id,
            'usuario_id' => $this->usuarioOperativo('capturista')->id,
            'intento' => $intento,
            'ciega' => $intento >= 2,
            'datos' => ['votos' => $votos, 'no_registradas' => 0, 'nulos' => 0],
            'estado' => 'enviada',
            'fecha_hora' => now(),
        ]);
    }

    private function actaVerificadaConCaptura(array $votos, int $listaNominal = 850): Acta
    {
        $casilla = $this->casillaDemo('16DEMO01B0001', 'B', $listaNominal);
        $acta = $this->actaEnEstado(Acta::ESTADO_VERIFICADA, $this->actaEsperadaDemo($casilla));
        $acta->update(['casilla_id' => $casilla->id]);

        $this->capturaDe($acta, $votos);

        return $acta;
    }

    public function test_acta_normal_queda_contabilizada(): void
    {
        $acta = $this->actaVerificadaConCaptura(['1' => 100, '2' => 50]);

        $this->contabilizacion->evaluarAutomatica($acta);

        $acta = $acta->fresh();
        $this->assertTrue((bool) $acta->contabilizada);
        $this->assertSame(Acta::ESTADO_CONTABILIZADA, $acta->estado);
        $this->assertNull($acta->motivo_no_contabilizacion);
    }

    public function test_excede_lista_nominal_no_contabiliza(): void
    {
        $acta = $this->actaVerificadaConCaptura(['1' => 900], listaNominal: 850);

        $this->contabilizacion->evaluarAutomatica($acta);

        $acta = $acta->fresh();
        $this->assertFalse((bool) $acta->contabilizada);
        $this->assertSame('excede_lista_nominal', $acta->motivo_no_contabilizacion);
        $this->assertSame(Acta::ESTADO_NO_CONTABILIZADA, $acta->estado);
        $this->assertStringContainsString('Excede lista nominal', (string) $acta->observaciones);
    }

    public function test_todos_ilegibles_o_sin_dato_no_contabiliza(): void
    {
        $acta = $this->actaVerificadaConCaptura(['1' => 0, '2' => 0]);

        $this->contabilizacion->evaluarAutomatica($acta);

        $acta = $acta->fresh();
        $this->assertFalse((bool) $acta->contabilizada);
        $this->assertSame('todos_ilegibles_sin_dato', $acta->motivo_no_contabilizacion);
        $this->assertSame(Acta::ESTADO_NO_CONTABILIZADA, $acta->estado);
    }

    public function test_evaluar_automatica_es_idempotente_fuera_de_verificada(): void
    {
        $acta = $this->actaVerificadaConCaptura(['1' => 10]);

        $this->contabilizacion->evaluarAutomatica($acta);
        $estado = $acta->fresh()->estado;

        // Segunda llamada: no vuelve a transicionar ni duplica efectos.
        $this->contabilizacion->evaluarAutomatica($acta->fresh());

        $this->assertSame($estado, $acta->fresh()->estado);
    }

    private function actaEnValidacionPorDiscrepancia(): Acta
    {
        $casilla = $this->casillaDemo();
        $acta = $this->actaEnEstado(Acta::ESTADO_EN_VALIDACION, $this->actaEsperadaDemo($casilla));
        $acta->update(['casilla_id' => $casilla->id]);

        $this->capturaDe($acta, ['1' => 100], 1);
        $this->capturaDe($acta, ['1' => 90], 2);
        $this->capturaDe($acta, ['1' => 80], 3);

        Comparacion::query()->create([
            'acta_id' => $acta->id,
            'captura_a_id' => Captura::where('acta_id', $acta->id)->where('intento', 2)->value('id'),
            'captura_b_id' => Captura::where('acta_id', $acta->id)->where('intento', 3)->value('id'),
            'resultado' => 'diferentes',
            'detalles' => ['diferencias' => [['campo' => '1', 'captura_a' => 90, 'captura_b' => 80]]],
            'fecha_hora' => now(),
        ]);

        return $acta;
    }

    public function test_validacion_no_contabilizada_sin_coordinador(): void
    {
        $acta = $this->actaEnValidacionPorDiscrepancia();
        $validador = $this->usuarioOperativo('validador');

        $this->contabilizacion->resolver(
            acta: $acta,
            validador: $validador,
            tipificacion: 'divergencia_letra_numero',
            decision: 'no_contabilizada',
            resolucion: 'Cotejo con imagen: se confirma divergencia; no contabiliza.',
        );

        $acta = $acta->fresh();
        $this->assertFalse((bool) $acta->contabilizada);
        $this->assertSame('otro', $acta->motivo_no_contabilizacion);
        $this->assertSame(Acta::ESTADO_NO_CONTABILIZADA, $acta->estado);

        $this->assertDatabaseHas('oltp_validaciones', [
            'acta_id' => $acta->id,
            'decision' => 'no_contabilizada',
            'tipificacion' => 'divergencia_letra_numero',
        ]);

        $this->assertSame(1, EventoTrazabilidad::query()
            ->where('acta_id', $acta->id)
            ->where('evento', 'validacion')
            ->count());
    }

    public function test_contabilizar_tras_discrepancia_requiere_coordinador(): void
    {
        $acta = $this->actaEnValidacionPorDiscrepancia();
        $validador = $this->usuarioOperativo('validador');

        $this->expectException(ValidacionNoPermitidaException::class);

        $this->contabilizacion->resolver(
            acta: $acta,
            validador: $validador,
            tipificacion: 'otra',
            decision: 'contabilizada',
            resolucion: 'Cotejo favorable',
        );
    }

    public function test_contabilizar_tras_discrepancia_con_autorizacion_de_coordinacion(): void
    {
        $acta = $this->actaEnValidacionPorDiscrepancia();
        $validador = $this->usuarioOperativo('validador');
        $coordinador = $this->usuarioOperativo('coordinacion_validacion');

        $this->assertTrue($coordinador->tienePermiso('validacion.autorizar'));

        $this->contabilizacion->resolver(
            acta: $acta,
            validador: $validador,
            tipificacion: 'otra',
            decision: 'contabilizada',
            resolucion: 'Cotejo con imagen confirma datos de la 2ª captura.',
            coordinador: $coordinador,
        );

        $acta = $acta->fresh();
        $this->assertTrue((bool) $acta->contabilizada);
        $this->assertSame(Acta::ESTADO_CONTABILIZADA, $acta->estado);

        $validacion = Validacion::query()->where('acta_id', $acta->id)->firstOrFail();
        $this->assertSame($coordinador->id, $validacion->coordinador_autorizacion_id);

        $this->assertSame(1, EventoTrazabilidad::query()
            ->where('acta_id', $acta->id)
            ->where('evento', 'autorizacion_coordinador')
            ->count());
    }

    public function test_coordinador_sin_permiso_es_rechazado(): void
    {
        $acta = $this->actaEnValidacionPorDiscrepancia();

        // Un capturista no tiene validacion.autorizar.
        $this->expectException(ValidacionNoPermitidaException::class);

        $this->contabilizacion->resolver(
            acta: $acta,
            validador: $this->usuarioOperativo('validador'),
            tipificacion: 'otra',
            decision: 'contabilizada',
            coordinador: $this->usuarioOperativo('capturista'),
        );
    }

    public function test_la_validacion_no_altera_el_contenido_de_las_capturas(): void
    {
        $acta = $this->actaEnValidacionPorDiscrepancia();

        $antes = Captura::query()->where('acta_id', $acta->id)->orderBy('intento')->get()->map->datos;

        $this->contabilizacion->resolver(
            acta: $acta,
            validador: $this->usuarioOperativo('validador'),
            tipificacion: 'divergencia_letra_numero',
            decision: 'no_contabilizada',
            resolucion: 'Se confirma divergencia tras cotejo.',
        );

        $despues = Captura::query()->where('acta_id', $acta->id)->orderBy('intento')->get()->map->datos;

        $this->assertEquals($antes->all(), $despues->all()); // CP-08: contenido intacto
    }

    public function test_resolver_fuera_de_validacion_es_rechazado(): void
    {
        $acta = $this->actaVerificadaConCaptura(['1' => 10]);

        $this->expectException(ValidacionNoPermitidaException::class);

        $this->contabilizacion->resolver(
            acta: $acta,
            validador: $this->usuarioOperativo('validador'),
            tipificacion: 'otra',
            decision: 'no_contabilizada',
        );
    }
}
