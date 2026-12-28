<?php

namespace Tests\Feature;

use App\Modules\Actas\Exceptions\TransicionInvalidaException;
use App\Modules\Actas\Models\Acta;
use App\Modules\Actas\Services\ActaStateMachine;
use App\Modules\Auditoria\Models\Auditoria;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ConstruyeActas;
use Tests\Support\CreaUsuariosOperativos;
use Tests\TestCase;

/**
 * Máquina de estados del acta (plan §4.4): transiciones válidas, bloqueo
 * post-publicación y auditoría de cada transición.
 */
class MaquinaEstadosActaTest extends TestCase
{
    use ConstruyeActas;
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    private ActaStateMachine $machine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);

        $this->machine = app(ActaStateMachine::class);
    }

    public function test_cadena_principal_completa(): void
    {
        $actor = $this->usuarioOperativo('admin_sistema');
        $acta = $this->actaEnEstado(Acta::ESTADO_ESPERADA);

        $cadena = [
            Acta::ESTADO_ACOPIADA,
            Acta::ESTADO_DIGITALIZADA,
            Acta::ESTADO_CAPTURADA_1,
            Acta::ESTADO_CAPTURADA_2,
            Acta::ESTADO_CAPTURADA_3,
            Acta::ESTADO_EN_VALIDACION,
            Acta::ESTADO_CONTABILIZADA,
            Acta::ESTADO_PUBLICADA,
            Acta::ESTADO_EMPAQUETADA,
            Acta::ESTADO_ARCHIVADA,
        ];

        foreach ($cadena as $estado) {
            $this->machine->transicionar($acta, $estado, $actor, ['motivo' => 'prueba']);
            $this->assertSame($estado, $acta->fresh()->estado);
        }
    }

    public function test_transicion_invalida_lanza_excepcion(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_ESPERADA);

        $this->expectException(TransicionInvalidaException::class);

        // esperada solo admite acopiada.
        $this->machine->transicionar($acta, Acta::ESTADO_PUBLICADA);
    }

    public function test_desde_publicada_no_retrocede(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_PUBLICADA);

        try {
            $this->machine->transicionar($acta, Acta::ESTADO_CAPTURADA_1);
            $this->fail('Debería bloquear el retroceso desde publicada.');
        } catch (TransicionInvalidaException $e) {
            $this->assertStringContainsString('inmutable', $e->getMessage());
        }

        // La cadena hacia adelante sí procede.
        $this->machine->transicionar($acta, Acta::ESTADO_EMPAQUETADA);
        $this->machine->transicionar($acta, Acta::ESTADO_ARCHIVADA);

        $this->expectException(TransicionInvalidaException::class);

        $this->machine->transicionar($acta->fresh(), Acta::ESTADO_PUBLICADA);
    }

    public function test_archivada_es_terminal(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_ARCHIVADA);

        $this->assertSame([], $this->machine->siguientes(Acta::ESTADO_ARCHIVADA));

        $this->expectException(TransicionInvalidaException::class);

        $this->machine->transicionar($acta, Acta::ESTADO_PUBLICADA);
    }

    public function test_toda_transicion_queda_auditada(): void
    {
        $actor = $this->usuarioOperativo('admin_sistema');
        $acta = $this->actaEnEstado(Acta::ESTADO_ACOPIADA);

        $antes = Auditoria::query()->count();

        $this->machine->transicionar($acta, Acta::ESTADO_DIGITALIZADA, $actor, ['motivo' => 'imagen_alta']);

        $this->assertSame($antes + 1, Auditoria::query()->count());
        $this->assertDatabaseHas('seg_auditoria', [
            'accion' => 'acta.transicion',
            'esquema_tabla' => 'oltp_actas',
            'registro_id' => $acta->id,
        ]);
    }

    public function test_fuera_catalogo_solo_admite_publicacion(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_FUERA_CATALOGO);

        $this->assertSame([Acta::ESTADO_PUBLICADA], $this->machine->siguientes(Acta::ESTADO_FUERA_CATALOGO));

        $this->expectException(TransicionInvalidaException::class);

        // DEV-02 (ver docs/DESVIACIONES_MYSQL.md): el CHECK de BD y la máquina
        // no permiten que un acta fuera de catálogo transite captura/verificación.
        $this->machine->transicionar($acta, Acta::ESTADO_CAPTURADA_1);
    }
}
