<?php

namespace Tests\Feature;

use App\Modules\Actas\Models\Acta;
use App\Modules\Actas\Models\Incidencia;
use App\Modules\Imagenes\Models\ActaImagen;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ConstruyeActas;
use Tests\Support\CreaUsuariosOperativos;
use Tests\TestCase;

/**
 * Acceso HTTP del núcleo operativo (Fase 2): permisos por rol, flujo de
 * acopio→captura→comparación y gates de separación de funciones (RD-005).
 */
class BackofficeNucleoTest extends TestCase
{
    use ConstruyeActas;
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);
    }

    public function test_acopio_crea_acta_y_exige_permiso(): void
    {
        $esperada = $this->actaEsperadaDemo();

        // Sin permiso de acopio (capturista) → 403.
        $capturista = $this->usuarioOperativo('capturista');
        $this->actingAs($capturista->user)
            ->post(route('backoffice.acopio.guardar'), ['modo' => 'catalogo', 'acta_esperada_id' => $esperada->id])
            ->assertForbidden();

        // Con permiso (coordinación de operación) → crea el acta.
        $coordinacion = $this->usuarioOperativo('coordinacion_operacion');
        $this->actingAs($coordinacion->user)
            ->post(route('backoffice.acopio.guardar'), ['modo' => 'catalogo', 'acta_esperada_id' => $esperada->id])
            ->assertRedirect();

        $this->assertDatabaseHas('oltp_actas', [
            'acta_esperada_id' => $esperada->id,
            'estado' => Acta::ESTADO_ACOPIADA,
        ]);
    }

    public function test_flujo_captura_http_1y2_iguales_contabiliza(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_DIGITALIZADA);
        $opcion = $this->opcionDemo();

        $capturista1 = $this->usuarioOperativo('capturista');
        $capturista2 = $this->usuarioOperativo('capturista');

        $datos = [
            'votos' => [(string) $opcion->id => 120],
            'no_registradas' => 4,
            'nulos' => 2,
        ];

        // Captura 1.
        $this->actingAs($capturista1->user)
            ->post(route('backoffice.captura.guardar', $acta), $datos)
            ->assertRedirect();

        $this->assertSame(Acta::ESTADO_CAPTURADA_1, $acta->fresh()->estado);

        // El mismo capturista no puede repetir (ceguedad) → redirige con error.
        $this->actingAs($capturista1->user)
            ->get(route('backoffice.captura.formulario', $acta))
            ->assertRedirect(route('backoffice.captura.cola'));

        // Captura 2 (ciega, otro capturista, mismos datos) → concluye.
        $this->actingAs($capturista2->user)
            ->post(route('backoffice.captura.guardar', $acta), $datos)
            ->assertRedirect();

        $acta = $acta->fresh();
        $this->assertSame(Acta::ESTADO_CONTABILIZADA, $acta->estado);
        $this->assertTrue((bool) $acta->contabilizada);
        $this->assertSame(2, $acta->capturas()->count());
        $this->assertTrue((bool) $acta->capturas()->where('intento', 2)->value('ciega'));
    }

    public function test_formulario_de_captura_exige_rol_y_permiso(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_DIGITALIZADA);

        // Validador sin captura.ejecutar → 403.
        $validador = $this->usuarioOperativo('validador');
        $this->actingAs($validador->user)
            ->get(route('backoffice.captura.formulario', $acta))
            ->assertForbidden();

        // Capturista con permiso → 200.
        $capturista = $this->usuarioOperativo('capturista');
        $this->actingAs($capturista->user)
            ->get(route('backoffice.captura.formulario', $acta))
            ->assertOk();
    }

    public function test_validacion_exige_permiso_de_validacion(): void
    {
        $capturista = $this->usuarioOperativo('capturista');

        $this->actingAs($capturista->user)
            ->get(route('backoffice.validacion.cola'))
            ->assertForbidden();

        $validador = $this->usuarioOperativo('validador');

        $this->actingAs($validador->user)
            ->get(route('backoffice.validacion.cola'))
            ->assertOk();
    }

    public function test_imagen_requiere_permiso_de_consulta_de_actas(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_DIGITALIZADA);

        $imagen = ActaImagen::query()->create([
            'acta_id' => $acta->id,
            'objeto_ruta' => 'actas/'.$acta->id.'/inexistente_v1.png',
            'hash_sha256' => str_repeat('a', 64),
            'mime' => 'image/png',
            'tamano_bytes' => 1024,
            'version' => 1,
            'es_principal' => true,
            'origen' => 'CATD',
            'fecha_digitalizacion' => now(),
        ]);

        // seguridad_info solo tiene auditoria.consultar: sin actas.consultar → 403.
        $seguridad = $this->usuarioOperativo('seguridad_info');

        $this->actingAs($seguridad->user)
            ->get(route('backoffice.actas.imagen.show', [$acta, $imagen]))
            ->assertForbidden();
    }

    public function test_cotejo_exige_permiso_de_verificacion(): void
    {
        $acta = $this->actaEnEstado(Acta::ESTADO_DIGITALIZADA);

        $capturista = $this->usuarioOperativo('capturista');
        $this->actingAs($capturista->user)
            ->post(route('backoffice.actas.cotejo', $acta), ['cotejada' => 'SI'])
            ->assertForbidden();

        $verificador = $this->usuarioOperativo('verificador');
        $this->actingAs($verificador->user)
            ->post(route('backoffice.actas.cotejo', $acta), ['cotejada' => 'SI'])
            ->assertRedirect();

        $this->assertSame('SI', $acta->fresh()->cotejada);
    }

    public function test_incidencias_reporte_y_resolucion(): void
    {
        $operacion = $this->usuarioOperativo('coordinacion_operacion');

        $this->actingAs($operacion->user)
            ->post(route('backoffice.incidencias.store'), [
                'tipo' => 'imagen_danada',
                'descripcion' => 'Imagen ilegible en digitalización (prueba).',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('oltp_incidencias', [
            'tipo' => 'imagen_danada',
            'estado' => 'abierta',
        ]);

        $incidenciaId = Incidencia::query()->value('id');

        $this->actingAs($operacion->user)
            ->post(route('backoffice.incidencias.resolver', $incidenciaId))
            ->assertRedirect();

        $this->assertDatabaseHas('oltp_incidencias', [
            'id' => $incidenciaId,
            'estado' => 'resuelta',
        ]);
    }
}
