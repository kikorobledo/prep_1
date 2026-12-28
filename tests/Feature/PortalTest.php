<?php

namespace Tests\Feature;

use App\Modules\Actas\Models\Acta;
use App\Modules\Captura\Models\Captura;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Imagenes\Models\ActaImagen;
use App\Modules\Publicacion\Models\ActaPublicada;
use App\Modules\Publicacion\Models\ArchivoPublicado;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Publicacion\Services\PublicacionService;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ConstruyeActas;
use Tests\Support\CreaUsuariosOperativos;
use Tests\TestCase;

/**
 * Portal público (Fase 4, Gate 4):
 *  - navegable con datos simulados y marca [SIMULADO] visible;
 *  - vistas concilian con lo contabilizado (CP-07) y porcentajes truncados;
 *  - "Tu Sección": búsqueda de actas por casilla;
 *  - lee EXCLUSIVAMENTE de pub (nunca oltp, RD-065);
 *  - cabeceras de seguridad (RD-074) y rate limiting (RD-073).
 */
class PortalTest extends TestCase
{
    use ConstruyeActas;
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    private CortePublicacion $corte;

    private Acta $actaA;

    private Acta $actaB;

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

        [$this->corte, $this->actaA, $this->actaB] = $this->construirYEjecutarCorte();
    }

    /**
     * @return array{0: CortePublicacion, 1: Acta, 2: Acta}
     */
    private function construirYEjecutarCorte(): array
    {
        $eleccion = $this->eleccionDemo(Eleccion::GUBERNATURA);
        $opA = $this->opcionDemo(9001, 'entidad', $eleccion->id);
        $opB = $this->opcionDemo(9002, 'entidad', $eleccion->id);

        // Acta A: contabilizada, 55 votos, casilla 445 (participación 12.3595% truncado).
        $casillaA = $this->casillaDemo('16DEMO01B0001', 'B', 445);
        $actaA = $this->actaEnEstado(Acta::ESTADO_CONTABILIZADA, $this->actaEsperadaDemo($casillaA));
        $actaA->update(['contabilizada' => true]);
        $this->capturaDe($actaA, [(string) $opA->id => 55, (string) $opB->id => 0]);

        // Imagen principal de A: se congela en el snapshot (visor del portal).
        $ruta = "actas/{$actaA->id}/principal.png";
        Storage::disk('private')->put($ruta, $this->png);
        ActaImagen::query()->create([
            'acta_id' => $actaA->id,
            'objeto_ruta' => $ruta,
            'hash_sha256' => hash('sha256', $this->png),
            'mime' => 'image/png',
            'tamano_bytes' => strlen($this->png),
            'es_principal' => true,
        ]);

        // Acta B: NO contabilizada, en OTRA casilla (999 no debe sumar).
        $casillaB = $this->casillaDemo('16DEMO02B0002', 'B', 850);
        $actaB = $this->actaEnEstado(Acta::ESTADO_NO_CONTABILIZADA, $this->actaEsperadaDemo($casillaB));
        $actaB->update(['contabilizada' => false, 'motivo_no_contabilizacion' => 'excede_lista_nominal']);
        $this->capturaDe($actaB, [(string) $opA->id => 999]);

        $corte = app(PublicacionService::class)->ejecutarCorte($eleccion);

        return [$corte, $actaA->fresh(), $actaB->fresh()];
    }

    /**
     * @param  array<string, int>  $votos
     */
    private function capturaDe(Acta $acta, array $votos): Captura
    {
        return Captura::query()->create([
            'acta_id' => $acta->id,
            'usuario_id' => $this->usuarioOperativo('capturista')->id,
            'intento' => 1,
            'ciega' => false,
            'datos' => ['votos' => $votos, 'no_registradas' => 0, 'nulos' => 0],
            'estado' => 'enviada',
            'fecha_hora' => now(),
        ]);
    }

    public function test_portada_con_marca_simulada_y_cabeceras(): void
    {
        $respuesta = $this->get('/portal');

        $respuesta->assertOk();
        $respuesta->assertSee('[SIMULADO]', false);
        $respuesta->assertSee('Elección demo GUB', false);
        $respuesta->assertSee($this->corte->etiqueta);
        $respuesta->assertSee('12.3595'); // participación truncada (CP-06)

        // RD-074: cabeceras de seguridad.
        $respuesta->assertHeader('X-Content-Type-Options', 'nosniff');
        $respuesta->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $respuesta->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        // RD-073: rate limiting.
        $respuesta->assertHeader('X-RateLimit-Limit');
    }

    public function test_resultados_concilian_con_lo_contabilizado(): void
    {
        $respuesta = $this->get('/portal/elecciones/GUB/resultados');

        $respuesta->assertOk();

        // CP-07: la pantalla muestra lo contabilizado (55 de A). Si la acta B
        // (999, no contabilizada) sumara indebidamente, la opción 9001 mostraría
        // 1,054 — eso nunca debe aparecer.
        $respuesta->assertSee('[SIMULADO] Opción 9001', false);
        $respuesta->assertSee('12.3595');     // participación truncada
        $respuesta->assertSee('100.0000');    // 55/55 = 100% truncado
        $respuesta->assertDontSee('1,054');   // 55 + 999 no contabilizada
    }

    public function test_resultados_respetan_filtro_de_nivel(): void
    {
        $this->get('/portal/elecciones/GUB/resultados?nivel=entidad')->assertOk()->assertSee('Total', false);
        $this->get('/portal/elecciones/GUB/resultados?nivel=inexistente')
            ->assertOk()
            ->assertSee('Sin resultados para este filtro', false);
    }

    public function test_tu_seccion_busca_actas_por_casilla(): void
    {
        $todas = $this->get('/portal/elecciones/GUB/actas');
        $todas->assertOk();
        $todas->assertSee($this->actaA->clave_acta);
        $todas->assertSee($this->actaB->clave_acta);

        $porCasilla = $this->get('/portal/elecciones/GUB/actas?casilla=16DEMO01B0001');
        $porCasilla->assertOk();
        $porCasilla->assertSee($this->actaA->clave_acta);
        $porCasilla->assertDontSee($this->actaB->clave_acta);
    }

    public function test_detalle_de_acta_muestra_snapshot_hash_e_imagen(): void
    {
        $respuesta = $this->get('/portal/elecciones/GUB/actas/'.$this->actaA->clave_acta);

        $respuesta->assertOk();
        $respuesta->assertSee($this->actaA->clave_acta);
        $respuesta->assertSee('55');
        $respuesta->assertSee(substr((string) ActaPublicada::query()
            ->where('acta_id', $this->actaA->id)
            ->value('hash_snapshot'), 0, 32));

        // El visor apunta a la API pública con verificación de hash.
        $respuesta->assertSee(route('api.v1.actas.imagen', ['clave' => 'GUB', 'claveActa' => $this->actaA->clave_acta]), false);
    }

    public function test_acta_sin_imagen_y_acta_inexistente(): void
    {
        $sinImagen = $this->get('/portal/elecciones/GUB/actas/'.$this->actaB->clave_acta);
        $sinImagen->assertOk()->assertSee('no tiene imagen digitalizada', false);

        $this->get('/portal/elecciones/GUB/actas/NO-EXISTE')->assertNotFound();
        $this->get('/portal/elecciones/XXX/resultados')->assertNotFound();
        $this->get('/portal/elecciones/XXX/actas')->assertNotFound();
        $this->get('/portal/elecciones/XXX/cortes')->assertNotFound();
    }

    public function test_historial_de_cortes_con_hashes(): void
    {
        $respuesta = $this->get('/portal/elecciones/GUB/cortes');

        $respuesta->assertOk();
        $respuesta->assertSee($this->corte->etiqueta);
        $respuesta->assertSee((string) $this->corte->hash_paquete);
    }

    public function test_guia_y_descargas(): void
    {
        $respuesta = $this->get('/portal/guia');

        $respuesta->assertOk();
        $respuesta->assertSee('Formato 18.5', false);
        $respuesta->assertSee('CONTABILIZADA=1', false);
        $respuesta->assertSee('sha256sum archivo.zip', false);

        // Archivos del corte con enlace de descarga verificado por la API.
        $zip = ArchivoPublicado::query()
            ->where('corte_id', $this->corte->id)
            ->where('tipo', 'zip')
            ->firstOrFail();

        $respuesta->assertSee($zip->nombre_oficial);
        $respuesta->assertSee('/api/v1/descargas/'.$zip->id, false);
    }

    public function test_el_portal_nunca_consulta_tablas_oltp(): void
    {
        // RD-065/D-10: el portal lee exclusivamente de pub (+ cat de referencia).
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->get('/portal')->assertOk();
        $this->get('/portal/elecciones/GUB/resultados')->assertOk();
        $this->get('/portal/elecciones/GUB/actas')->assertOk();
        $this->get('/portal/elecciones/GUB/actas/'.$this->actaA->clave_acta)->assertOk();
        $this->get('/portal/elecciones/GUB/cortes')->assertOk();
        $this->get('/portal/guia')->assertOk();

        $consultasOltp = array_filter(
            DB::getQueryLog(),
            fn (array $consulta): bool => str_contains($consulta['query'], 'oltp_'),
        );

        DB::disableQueryLog();

        $this->assertSame([], $consultasOltp, 'El portal consultó tablas oltp (RD-065).');
    }

    public function test_sin_cortes_publicados_el_portal_muestra_estado_vacio(): void
    {
        // Un corte en generando no se publica ni se muestra.
        $this->corte->update(['estado' => CortePublicacion::ESTADO_GENERANDO]);

        $this->get('/portal')->assertOk()->assertSee('Sin cortes publicados todavía', false);
        $this->get('/portal/elecciones/GUB/resultados')->assertNotFound();
    }
}
