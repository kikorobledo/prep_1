<?php

namespace Tests\Feature;

use App\Modules\Actas\Models\Acta;
use App\Modules\Captura\Models\Captura;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Publicacion\Models\ArchivoPublicado;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Publicacion\Services\PublicacionService;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ConstruyeActas;
use Tests\Support\CreaUsuariosOperativos;
use Tests\TestCase;

/**
 * Backoffice de publicación (Fase 3):
 *  - índice visible para usuarios autenticados (consulta);
 *  - generar corte exige publicacion.ejecutar (RD-005/RD-068);
 *  - descarga de archivos con verificación de hash.
 */
class BackofficePublicacionTest extends TestCase
{
    use ConstruyeActas;
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);

        Storage::fake('private');
    }

    private function actaContabilizada(): Acta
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

        return $acta;
    }

    public function test_sin_sesion_redirige_a_login(): void
    {
        $this->get('/backoffice/publicacion')->assertRedirect('/login');
    }

    public function test_capturista_sin_permiso_no_puede_generar_corte(): void
    {
        $this->actaContabilizada();
        $this->actingAs($this->usuarioOperativo('capturista')->user)->post('/backoffice/publicacion', [
            'eleccion' => Eleccion::GUBERNATURA,
        ])->assertForbidden();

        $this->assertSame(0, CortePublicacion::query()->count());
    }

    public function test_coordinacion_genera_corte_desde_backoffice(): void
    {
        $this->actaContabilizada();

        $usuario = $this->usuarioOperativo('coordinacion_operacion');

        $respuesta = $this->actingAs($usuario->user)
            ->post('/backoffice/publicacion', ['eleccion' => Eleccion::GUBERNATURA]);

        $respuesta->assertRedirect();
        $respuesta->assertSessionHas('exito');

        $corte = CortePublicacion::query()->firstOrFail();
        $this->assertSame(CortePublicacion::ESTADO_PUBLICADO, $corte->estado);
        $this->assertSame(1, $corte->numero_corte);

        // El índice muestra el corte.
        $this->get('/backoffice/publicacion')
            ->assertOk()
            ->assertSee($corte->etiqueta);
    }

    public function test_descarga_de_archivo_verifica_permiso_y_hash(): void
    {
        $this->actaContabilizada();
        app(PublicacionService::class)->ejecutarCorte($this->eleccionDemo(Eleccion::GUBERNATURA));

        $archivo = ArchivoPublicado::query()->where('tipo', 'zip')->firstOrFail();

        // Sin permiso: 403.
        $this->actingAs($this->usuarioOperativo('capturista')->user)
            ->get("/backoffice/publicacion/archivos/{$archivo->id}")
            ->assertForbidden();

        // Con permiso: descarga con hash verificable.
        $coordinador = $this->usuarioOperativo('coordinacion_operacion');

        $descarga = $this->actingAs($coordinador->user)
            ->get("/backoffice/publicacion/archivos/{$archivo->id}");

        $descarga->assertOk();
        $this->assertSame($archivo->hash_sha256, $descarga->headers->get('X-Archivo-Hash'));
        $this->assertStringContainsString($archivo->nombre_oficial, (string) $descarga->headers->get('Content-Disposition'));
    }
}
