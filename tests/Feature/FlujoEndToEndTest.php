<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Actas\Models\Acta;
use App\Modules\Captura\Models\Captura;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Imagenes\Services\ImagenService;
use App\Modules\Publicacion\Models\ArchivoPublicado;
use App\Modules\Publicacion\Services\ConciliacionService;
use App\Modules\Publicacion\Services\PublicacionService;
use App\Modules\Validacion\Services\ContabilizacionService;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ConstruyeActas;
use Tests\Support\CreaUsuariosOperativos;
use Tests\TestCase;

/**
 * Flujo end-to-end (Fase 5, Gate 5 — pruebas funcionales).
 *
 * Recorrido completo: acopio → imagen → captura redundante coincidente →
 * contabilización automática → corte de publicación → conciliación →
 * portal público y API pública muestran exactamente lo contabilizado.
 * Los tramos operativos están cubiertos a su nivel por las pruebas de Fase
 * 2/3; aquí se verifica la integración entre módulos y la integridad del
 * dato en cada salto (RD-003: evidencia).
 */
class FlujoEndToEndTest extends TestCase
{
    use ConstruyeActas;
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    private string $png;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);

        Storage::fake('private');

        $this->png = (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        );
    }

    /**
     * @param  array<string, int>  $votos
     */
    private function capturaDe(Acta $acta, array $votos, int $intento): Captura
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

    public function test_ciclo_completo_de_un_acta_hasta_el_portal_y_la_api(): void
    {
        $eleccion = $this->eleccionDemo(Eleccion::GUBERNATURA);
        $opA = $this->opcionDemo(9001, 'entidad', $eleccion->id);
        $casilla = $this->casillaDemo('16DEMO01B0001', 'B', 445);

        // 1. Acopio: acta recibida en CATD.
        $acta = $this->actaEnEstado(Acta::ESTADO_ACOPIADA, $this->actaEsperadaDemo($casilla));

        // 2. Digitalización: imagen con hash SHA-256 (fuera del webroot).
        $imagen = app(ImagenService::class)->registrar(
            $acta,
            UploadedFile::fake()->createWithContent('acta.png', $this->png, 'image/png'),
        );
        $this->assertSame(Acta::ESTADO_DIGITALIZADA, $acta->fresh()->estado);

        // 3. Captura redundante coincidente (intentos 1 y 2 iguales).
        $acta->update(['estado' => Acta::ESTADO_VERIFICADA]);
        $this->capturaDe($acta, [(string) $opA->id => 55], 1);
        $this->capturaDe($acta, [(string) $opA->id => 55], 2);

        // 4. Contabilización automática (regla normal: no excede lista nominal).
        app(ContabilizacionService::class)->evaluarAutomatica($acta->fresh());
        $this->assertSame(Acta::ESTADO_CONTABILIZADA, $acta->fresh()->estado);

        // 5. Corte de publicación.
        $corte = app(PublicacionService::class)->ejecutarCorte($eleccion);
        $this->assertSame('publicado', $corte->estado);

        // 6. Conciliación interna (CP-07): resumen y agregados cuadran.
        $conciliacion = app(ConciliacionService::class)->conciliar($corte->fresh());
        $this->assertTrue($conciliacion['concilia'], var_export($conciliacion['diferencias'], true));

        // 7. Portal público: muestra exactamente lo contabilizado.
        $this->get('/portal')->assertOk()->assertSee($corte->etiqueta);
        $this->get('/portal/elecciones/GUB/resultados')
            ->assertOk()
            ->assertSee('12.3595')      // 55/445 truncado (CP-06)
            ->assertSee('[SIMULADO] Opción 9001', false);

        $this->get('/portal/elecciones/GUB/actas/'.$acta->clave_acta)
            ->assertOk()
            ->assertSee($acta->clave_acta);

        // 8. API pública: mismos números, snapshot con la imagen congelada.
        $api = $this->getJson('/api/v1/elecciones/GUB/actas/'.$acta->clave_acta);
        $api->assertOk();
        $this->assertSame(1, $api->json('data.snapshot.CONTABILIZADA'));
        $this->assertSame(55, $api->json('data.snapshot.TOTAL_VOTOS_CALCULADO'));
        $this->assertSame($imagen->hash_sha256, $api->json('data.imagen_hash'));

        $imagenApi = $this->get('/api/v1/elecciones/GUB/actas/'.$acta->clave_acta.'/imagen');
        $this->assertSame(200, $imagenApi->status());
        $this->assertSame($imagen->hash_sha256, $imagenApi->headers->get('X-Imagen-Hash'));

        // 9. Descarga del paquete 18.5 verificable.
        $zip = ArchivoPublicado::query()->where('corte_id', $corte->id)->where('tipo', 'zip')->firstOrFail();
        $descarga = $this->get('/api/v1/descargas/'.$zip->id);
        $this->assertSame(200, $descarga->status());
        $this->assertSame($zip->hash_sha256, $descarga->headers->get('X-Archivo-Hash'));
    }

    public function test_ingesta_presetacasilla_llega_al_portal(): void
    {
        // Acta ya contabilizada (tramo operativo cubierto en Fase 2): la
        // ingesta añade la imagen PREP_Casilla y el corte la publica.
        $eleccion = $this->eleccionDemo(Eleccion::GUBERNATURA);
        $opA = $this->opcionDemo(9001, 'entidad', $eleccion->id);
        $casilla = $this->casillaDemo('16DEMO03B0003', 'B', 850);

        $acta = $this->actaEnEstado(Acta::ESTADO_CONTABILIZADA, $this->actaEsperadaDemo($casilla));
        $acta->update(['contabilizada' => true]);
        $this->capturaDe($acta, [(string) $opA->id => 40], 1);

        // Ingesta con token de servicio (ability ingesta).
        $servicio = User::factory()->create();
        $token = $servicio->createToken('PREP Casilla QA', ['ingesta'], now()->addDay())->plainTextToken;

        $ingesta = $this->withToken($token)->postJson('/api/ingesta/imagenes', [
            'clave_acta' => $acta->clave_acta,
            'origen' => 'PREP_Casilla',
            'mime' => 'image/png',
            'hash_sha256' => hash('sha256', $this->png),
            'imagen_base64' => base64_encode($this->png),
        ]);

        $ingesta->assertCreated();

        // Corte y verificación portal/API: la imagen congelada es la de ingesta.
        app(PublicacionService::class)->ejecutarCorte($eleccion);

        $api = $this->getJson('/api/v1/elecciones/GUB/actas/'.$acta->clave_acta);
        $api->assertOk();
        $this->assertSame(hash('sha256', $this->png), $api->json('data.imagen_hash'));

        $imagenApi = $this->get('/api/v1/elecciones/GUB/actas/'.$acta->clave_acta.'/imagen');
        $this->assertSame(200, $imagenApi->status());
        $this->assertSame($this->png, $imagenApi->content());
    }
}
