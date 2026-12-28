<?php

namespace Tests\Feature;

use App\Modules\Actas\Models\Acta;
use App\Modules\Actas\Services\ActaStateMachine;
use App\Modules\Captura\Exceptions\CapturaNoPermitidaException;
use App\Modules\Captura\Models\Captura;
use App\Modules\Captura\Models\Comparacion;
use App\Modules\Captura\Services\AsignacionService;
use App\Modules\Captura\Services\ComparacionService;
use App\Modules\Identidad\Models\Usuario;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ConstruyeActas;
use Tests\Support\CreaUsuariosOperativos;
use Tests\TestCase;

/**
 * Flujo end-to-end de la captura redundante (PTO, CP-09):
 *  - 1ª y 2ª coinciden → verificada (+ contabilización automática);
 *  - discrepancia 1v2 → tercera captura (ciega);
 *  - 2ª y 3ª coinciden → verificada;
 *  - discrepancia persistente → validación;
 *  - ceguedad: capturista distinto por intento, intentos 2/3 ciegos
 *    (refuerzo por trigger de BD).
 */
class FlujoCapturaRedundanteTest extends TestCase
{
    use ConstruyeActas;
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    private AsignacionService $asignacion;

    private ComparacionService $comparacion;

    private ActaStateMachine $machine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);

        $this->asignacion = app(AsignacionService::class);
        $this->comparacion = app(ComparacionService::class);
        $this->machine = app(ActaStateMachine::class);

        $this->opcionDemo(); // catálogo de opciones para la elección demo
    }

    /**
     * @param  array<string, int>  $votos
     * @param  array<string, int>  $extra
     */
    private function datosCaptura(array $votos = [], array $extra = []): array
    {
        return [
            'votos' => $votos,
            'no_registradas' => $extra['no_registradas'] ?? 0,
            'nulos' => $extra['nulos'] ?? 0,
        ];
    }

    private function registrarCaptura(Acta $acta, Usuario $usuario, array $datos): Captura
    {
        $intento = $this->asignacion->validarElegibilidad($acta, $usuario);

        $captura = Captura::query()->create([
            'acta_id' => $acta->id,
            'usuario_id' => $usuario->id,
            'intento' => $intento,
            'ciega' => $this->asignacion->esCiega($intento),
            'datos' => $datos,
            'estado' => 'enviada',
            'fecha_hora' => now(),
        ]);

        $this->machine->transicionar($acta, 'capturada_'.$intento, $usuario);

        return $captura;
    }

    public function test_primera_capture_no_compara_falta_segunda(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_DIGITALIZADA);
        $c1 = $this->usuarioOperativo('capturista');

        $this->registrarCaptura($acta, $c1, $this->datosCaptura(['1' => 100]));

        $this->assertSame(Acta::ESTADO_CAPTURADA_1, $acta->fresh()->estado);
        $this->assertSame(0, Comparacion::query()->count());
    }

    public function test_capturas_iguales_concluyen_en_verificada_y_contabilizada(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_DIGITALIZADA);
        $datos = $this->datosCaptura(['1' => 100, '2' => 50], ['no_registradas' => 5, 'nulos' => 3]);

        $this->registrarCaptura($acta, $this->usuarioOperativo('capturista'), $datos);
        $this->registrarCaptura($acta, $this->usuarioOperativo('capturista'), $datos);

        $resultado = $this->comparacion->comparar($acta);

        $this->assertSame(ComparacionService::RESULTADO_CONCLUIDA, $resultado['resultado']);

        $acta = $acta->fresh();
        $this->assertSame(Acta::ESTADO_CONTABILIZADA, $acta->estado);
        $this->assertTrue((bool) $acta->contabilizada);
        $this->assertNull($acta->motivo_no_contabilizacion);

        $comparacion = Comparacion::query()->firstOrFail();
        $this->assertSame('iguales', $comparacion->resultado);
        $this->assertSame([], $comparacion->detalles['diferencias']);
        $this->assertSame(158, $comparacion->detalles['total_calculado_a']); // 100+50+5+3
    }

    public function test_discrepancia_entre_1_y_2_reqiere_tercera_capture(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_DIGITALIZADA);

        $this->registrarCaptura($acta, $this->usuarioOperativo('capturista'), $this->datosCaptura(['1' => 100]));
        $this->registrarCaptura($acta, $this->usuarioOperativo('capturista'), $this->datosCaptura(['1' => 90]));

        $resultado = $this->comparacion->comparar($acta);

        $this->assertSame(ComparacionService::RESULTADO_REQUIERE_TERERA, $resultado['resultado']);
        $this->assertSame(Acta::ESTADO_CAPTURADA_2, $acta->fresh()->estado);

        $comparacion = Comparacion::query()->firstOrFail();
        $this->assertSame('diferentes', $comparacion->resultado);
        $this->assertSame([['campo' => '1', 'captura_a' => 100, 'captura_b' => 90]], $comparacion->detalles['diferencias']);
    }

    public function test_tercera_capture_igual_a_segunda_concluye(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_DIGITALIZADA);
        $datosB = $this->datosCaptura(['1' => 90]);

        $this->registrarCaptura($acta, $this->usuarioOperativo('capturista'), $this->datosCaptura(['1' => 100]));
        $this->registrarCaptura($acta, $this->usuarioOperativo('capturista'), $datosB);
        $this->comparacion->comparar($acta); // requiere tercera

        $this->registrarCaptura($acta, $this->usuarioOperativo('capturista'), $datosB);
        $resultado = $this->comparacion->comparar($acta);

        $this->assertSame(ComparacionService::RESULTADO_CONCLUIDA, $resultado['resultado']);
        $this->assertSame(Acta::ESTADO_CONTABILIZADA, $acta->fresh()->estado);
        $this->assertSame(2, Comparacion::query()->count());
    }

    public function test_discrepancia_persistente_envia_a_validacion(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_DIGITALIZADA);

        $this->registrarCaptura($acta, $this->usuarioOperativo('capturista'), $this->datosCaptura(['1' => 100]));
        $this->registrarCaptura($acta, $this->usuarioOperativo('capturista'), $this->datosCaptura(['1' => 90]));
        $this->comparacion->comparar($acta);
        $this->registrarCaptura($acta, $this->usuarioOperativo('capturista'), $this->datosCaptura(['1' => 80]));

        $resultado = $this->comparacion->comparar($acta);

        $this->assertSame(ComparacionService::RESULTADO_PASA_VALIDACION, $resultado['resultado']);
        $this->assertSame(Acta::ESTADO_EN_VALIDACION, $acta->fresh()->estado);
    }

    public function test_capturista_no_puede_repetir_intento(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_DIGITALIZADA);
        $capturista = $this->usuarioOperativo('capturista');

        $this->registrarCaptura($acta, $capturista, $this->datosCaptura(['1' => 10]));

        $this->expectException(CapturaNoPermitidaException::class);

        // Mismo usuario intenta la segunda captura del acta.
        $this->asignacion->validarElegibilidad($acta->fresh(), $capturista);
    }

    public function test_trigger_de_bd_bloca_captura_no_ciega(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_CAPTURADA_1);

        // Primera captura (válida).
        Captura::query()->create([
            'acta_id' => $acta->id,
            'usuario_id' => $this->usuarioOperativo('capturista')->id,
            'intento' => 1,
            'ciega' => false,
            'datos' => $this->datosCaptura(),
            'estado' => 'enviada',
        ]);

        // Segunda captura NO ciega: el trigger la rechaza aunque el servicio
        // siempre fuerce ciega=true en intentos >= 2.
        $this->expectException(QueryException::class);

        Captura::query()->create([
            'acta_id' => $acta->id,
            'usuario_id' => $this->usuarioOperativo('capturista')->id,
            'intento' => 2,
            'ciega' => false,
            'datos' => $this->datosCaptura(),
            'estado' => 'enviada',
        ]);
    }

    public function test_intentos_agotados_bloean_nuevas_capturas(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_DIGITALIZADA);

        for ($i = 0; $i < 3; $i++) {
            $this->registrarCaptura($acta, $this->usuarioOperativo('capturista'), $this->datosCaptura(['1' => 10 + $i]));
        }

        $this->expectException(CapturaNoPermitidaException::class);

        $this->asignacion->proximoIntento($acta->fresh());
    }

    public function test_cola_pendiente_refleja_elegibilidad(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_DIGITALIZADA);
        $capturista = $this->usuarioOperativo('capturista');

        $this->assertCount(1, $this->asignacion->colaPendiente($capturista));

        $this->registrarCaptura($acta, $capturista, $this->datosCaptura(['1' => 10]));

        $this->assertCount(0, $this->asignacion->colaPendiente($capturista->fresh()));
    }
}
