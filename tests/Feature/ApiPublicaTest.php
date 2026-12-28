<?php

namespace Tests\Feature;

use App\Modules\Actas\Models\Acta;
use App\Modules\Captura\Models\Captura;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Imagenes\Models\ActaImagen;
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
 * API pública v1 (Fase 3, Gate 3):
 *  - solo lectura y SOLO desde pub (snapshot/agregados/archivos);
 *  - solo cortes publicados; 404 en actas no publicadas;
 *  - imágenes y descargas con verificación de hash SHA-256 (RD-070/CP-11);
 *  - rate limiting presente (RD-073).
 */
class ApiPublicaTest extends TestCase
{
    use ConstruyeActas;
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    private PublicacionService $publicacion;

    private CortePublicacion $corte;

    private Acta $acta;

    private string $png;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);

        Storage::fake('private');

        $this->publicacion = app(PublicacionService::class);

        // PNG 1x1 real.
        $this->png = (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        );

        $this->acta = $this->construirYPublicar();
        $this->corte = CortePublicacion::query()->firstOrFail();
    }

    private function construirYPublicar(): Acta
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

        // Imagen principal: la ruta y el hash se congelan en el snapshot.
        $ruta = "actas/{$acta->id}/principal.png";
        Storage::disk('private')->put($ruta, $this->png);

        ActaImagen::query()->create([
            'acta_id' => $acta->id,
            'objeto_ruta' => $ruta,
            'hash_sha256' => hash('sha256', $this->png),
            'mime' => 'image/png',
            'tamano_bytes' => strlen($this->png),
            'es_principal' => true,
        ]);

        $this->publicacion->ejecutarCorte($eleccion);

        return $acta->fresh();
    }

    public function test_listado_de_elecciones(): void
    {
        $respuesta = $this->getJson('/api/v1/elecciones');

        $respuesta->assertOk();
        $respuesta->assertHeader('X-RateLimit-Limit'); // RD-073

        $claves = array_column($respuesta->json('data'), 'clave');
        $this->assertContains(Eleccion::GUBERNATURA, $claves);
    }

    public function test_cortes_publicados_y_resumen(): void
    {
        $respuesta = $this->getJson('/api/v1/elecciones/GUB/cortes');
        $respuesta->assertOk();

        $cortes = $respuesta->json('data');
        $this->assertCount(1, $cortes);
        $this->assertSame(CortePublicacion::ESTADO_PUBLICADO, $cortes[0]['estado']);
        $this->assertSame($this->corte->etiqueta, $cortes[0]['etiqueta']);

        $resumen = $this->getJson("/api/v1/elecciones/GUB/cortes/{$this->corte->id}/resumen");
        $resumen->assertOk();
        $this->assertSame(10, $resumen->json('data.total_votos_c_cs'));
        $this->assertSame(1, $resumen->json('data.actas_contabilizadas'));
    }

    public function test_resultados_agregados_con_filtros(): void
    {
        $respuesta = $this->getJson('/api/v1/elecciones/GUB/resultados');
        $respuesta->assertOk();

        $resultados = $respuesta->json('data.resultados');
        $this->assertNotEmpty($resultados);

        $filaTotal = collect($resultados)->firstWhere('tipo_control', 'total');
        $this->assertNotNull($filaTotal);
        $this->assertSame(10, $filaTotal['votos']);

        $filtrado = $this->getJson('/api/v1/elecciones/GUB/resultados?nivel=entidad');
        $filtrado->assertOk();
        $this->assertNotEmpty($filtrado->json('data.resultados'));
    }

    public function test_detalle_de_acta_publicada(): void
    {
        $respuesta = $this->getJson("/api/v1/elecciones/GUB/actas/{$this->acta->clave_acta}");
        $respuesta->assertOk();

        $this->assertSame($this->acta->clave_acta, $respuesta->json('data.clave_acta'));
        $this->assertSame(1, $respuesta->json('data.snapshot.CONTABILIZADA'));
        $this->assertSame(64, strlen((string) $respuesta->json('data.hash_snapshot')));
    }

    public function test_acta_no_publicada_es_404(): void
    {
        $this->getJson('/api/v1/elecciones/GUB/actas/NO-EXISTE')->assertNotFound();
    }

    public function test_imagen_con_verificacion_de_hash(): void
    {
        $respuesta = $this->getJson("/api/v1/elecciones/GUB/actas/{$this->acta->clave_acta}/imagen");

        // El endpoint devuelve el objeto binario; getJson solo valida estado.
        $this->assertSame(200, $respuesta->status());
        $this->assertSame(hash('sha256', $this->png), $respuesta->headers->get('X-Imagen-Hash'));
        $this->assertSame($this->png, $respuesta->content());
    }

    public function test_descargas_listadas_y_disponibles(): void
    {
        $lista = $this->getJson('/api/v1/elecciones/GUB/descargas');
        $lista->assertOk();
        $this->assertCount(4, $lista->json('data'));

        $zip = collect($lista->json('data'))->firstWhere('tipo', 'zip');
        $this->assertNotNull($zip);

        $descarga = $this->get("/api/v1/descargas/{$zip['id']}");
        $this->assertSame(200, $descarga->status());
        $this->assertSame($zip['hash_sha256'], $descarga->headers->get('X-Archivo-Hash'));
        $this->assertStringContainsString('attachment', (string) $descarga->headers->get('Content-Disposition'));
    }

    public function test_descarga_inexistente_es_404(): void
    {
        $this->get('/api/v1/descargas/999999')->assertNotFound();
    }

    public function test_eleccion_inexistente_es_404(): void
    {
        $this->getJson('/api/v1/elecciones/XXX/cortes')->assertNotFound();
        $this->getJson('/api/v1/elecciones/XXX/resultados')->assertNotFound();
    }

    public function test_solo_cortes_publicados_se_exponen(): void
    {
        // Un corte en `generando` no debe aparecer en la API.
        $this->corte->update(['estado' => CortePublicacion::ESTADO_GENERANDO]);

        $this->getJson('/api/v1/elecciones/GUB/cortes')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/elecciones/GUB/actas/{$this->acta->clave_acta}")->assertNotFound();
    }
}
