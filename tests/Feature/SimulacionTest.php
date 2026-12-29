<?php

namespace Tests\Feature;

use App\Modules\Actas\Models\Acta;
use App\Modules\Catalogos\Models\Eleccion;
use App\Modules\Catalogos\Models\OpcionVoto;
use App\Modules\Publicacion\Models\CortePublicacion;
use App\Modules\Simulacion\Services\SimulacionService;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\CreaUsuariosOperativos;
use Tests\TestCase;
use ZipArchive;

/**
 * Simulacros (Fase 6, §4.10 — Gate 6).
 *
 * Verifica el ciclo "reproduce cortes y concilia contra CSV de referencia"
 * con datos sintéticos claramente marcados [SIMULADO] (RD-059/RD-063):
 * generación determinista e idempotente, paquete de referencia, carga de
 * paquetes propios, conciliación externa (CP-07) y salvaguarda
 * PREP_SIMULADO (RD-003: evidencia reproducible).
 */
class SimulacionTest extends TestCase
{
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);

        Storage::fake('private');

        // capturista/coordenación: cualquier usuario activo sirve como actor
        // de las capturas sintéticas.
        $this->usuarioOperativo('coordinacion_operacion');
    }

    private function eleccionGub(): Eleccion
    {
        return Eleccion::query()->where('clave', Eleccion::GUBERNATURA)->firstOrFail();
    }

    public function test_genera_datos_sinteticos_deterministas_e_idempotentes(): void
    {
        $service = app(SimulacionService::class);
        $eleccion = $this->eleccionGub();

        $primera = $service->generarDatos($eleccion, 3, 4, 4);
        $segunda = $service->generarDatos($eleccion, 3, 4, 4);

        $this->assertSame(12, $primera['actas']);
        $this->assertSame(0, $segunda['actas'], 'Re-ejecutar no debe duplicar actas (idempotencia).');
        $this->assertSame(12, Acta::query()->where('election_id', $eleccion->id)->count());

        // Marca visible en todos los datos sintéticos (RD-059/RD-063).
        $acta = Acta::query()->where('clave_acta', 'SIM-GUB-00001')->firstOrFail();
        $this->assertStringContainsString('[SIMULADO]', (string) $acta->observaciones);

        // Composición por diseño (cobertura CP-08 en el simulacro):
        // cada 10 → no contabilizada por exceder lista nominal.
        $excede = Acta::query()->where('clave_acta', 'SIM-GUB-00010')->firstOrFail();
        $this->assertSame(Acta::ESTADO_NO_CONTABILIZADA, $excede->estado);
        $this->assertSame('excede_lista_nominal', $excede->motivo_no_contabilizacion);

        // Cada 12 → fuera de catálogo (sin acta esperada ni casilla).
        $fuera = Acta::query()->where('clave_acta', 'SIM-GUB-00012')->firstOrFail();
        $this->assertSame(Acta::ESTADO_FUERA_CATALOGO, $fuera->estado);
        $this->assertNull($fuera->acta_esperada_id);
        $this->assertNull($fuera->casilla_id);

        // Votos deterministas: acta 1, opciones i=0..3 → (7 + 13i) % 250.
        $datos = $acta->capturas()->firstOrFail()->datos;
        $ids = OpcionVoto::query()->where('election_id', $eleccion->id)->orderBy('id')->pluck('id');
        $esperados = [7, 20, 33, 46];

        foreach ($ids as $indice => $idOpcion) {
            $this->assertSame($esperados[$indice], $datos['votos'][$idOpcion]);
        }
    }

    public function test_paquete_referencia_contiene_actas_y_leeme_marcados(): void
    {
        $service = app(SimulacionService::class);
        $eleccion = $this->eleccionGub();

        $service->generarDatos($eleccion, 2, 3, 4);
        $ruta = $service->generarReferencia($eleccion);

        $this->assertTrue(Storage::disk('private')->exists($ruta));

        $zip = new ZipArchive;

        $this->assertTrue($zip->open(Storage::disk('private')->path($ruta)) === true);

        $nombres = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nombres[] = $zip->getNameIndex($i);
        }

        $this->assertSame(['ACTAS.csv', 'LEEME.txt'], $nombres);

        $leeme = (string) $zip->getFromName('LEEME.txt');
        $this->assertStringContainsString('[SIMULADO]', $leeme);

        $actasCsv = (string) $zip->getFromName('ACTAS.csv');
        $this->assertStringContainsString('CLAVE_ACTA', $actasCsv);
        $this->assertStringContainsString('SIM-GUB-00001', $actasCsv);
        $this->assertStringContainsString('SIMULADO', $actasCsv);

        $zip->close();
    }

    public function test_simulacro_completo_genera_corte_y_concilia_contra_referencia(): void
    {
        $service = app(SimulacionService::class);
        $eleccion = $this->eleccionGub();

        $service->generarDatos($eleccion, 3, 4, 4);
        $referencia = $service->generarReferencia($eleccion);
        $corte = $service->ejecutarCortePrueba($eleccion);

        $this->assertSame(CortePublicacion::ESTADO_PUBLICADO, $corte->estado);

        // Conciliación externa (CP-07): resumen y agregados contra el CSV.
        $resultado = $service->conciliarConReferencia($corte, $referencia);

        $this->assertTrue($resultado['concilia'], var_export($resultado['diferencias'], true));
    }

    public function test_cargar_paquete_es_idempotente_por_clave_acta(): void
    {
        $service = app(SimulacionService::class);
        $eleccion = $this->eleccionGub();

        $service->generarDatos($eleccion, 2, 3, 4);
        $referencia = $service->generarReferencia($eleccion);

        // Re-carga del mismo paquete: todo omitido (idempotente).
        $repetida = $service->cargarPaquete($eleccion, $referencia);
        $this->assertSame(0, $repetida['cargadas']);
        $this->assertSame(6, $repetida['omitidas']);

        // Paquete propio con claves nuevas: crea acta contabilizada + captura
        // cuando la casilla existe en catálogo; sin casilla, el acta se
        // trata como FUERA DE CATÁLOGO (D-03/CP-08) aunque el paquete la
        // marque contabilizada (el catálogo oficial es la fuente de verdad).
        $csv = "CLAVE_ACTA,TIPO_ACTA,CLAVE_CASILLA,CONTABILIZADA,TOTAL_VOTOS_CALCULADO,NO_REGISTRADAS,NULOS,VOTOS_9501\r\n"
            ."CARGA-00001,MR,16SIM911B0001,1,120,5,3,120\r\n"
            ."CARGA-00002,MR,,1,50,0,0,50\r\n";

        Storage::disk('private')->put('simulacion/CARGA_ACTAS.csv', $csv);

        $nueva = $service->cargarPaquete($eleccion, 'simulacion/CARGA_ACTAS.csv');
        $this->assertSame(2, $nueva['cargadas']);

        $acta = Acta::query()->where('clave_acta', 'CARGA-00001')->firstOrFail();
        $this->assertSame(Acta::ESTADO_CONTABILIZADA, $acta->estado);
        $this->assertTrue((bool) $acta->contabilizada);
        $this->assertNotNull($acta->acta_esperada_id);
        $this->assertStringContainsString('[SIMULADO]', (string) $acta->observaciones);

        $opcion = OpcionVoto::query()->where('election_id', $eleccion->id)->where('id_candidatura', 9501)->firstOrFail();
        $datos = $acta->capturas()->firstOrFail()->datos;

        $this->assertSame(120, $datos['votos'][$opcion->id]);
        $this->assertSame(5, $datos['no_registradas']);

        $sinCasilla = Acta::query()->where('clave_acta', 'CARGA-00002')->firstOrFail();
        $this->assertSame(Acta::ESTADO_FUERA_CATALOGO, $sinCasilla->estado);
        $this->assertNull($sinCasilla->contabilizada);
        $this->assertNull($sinCasilla->casilla_id);
    }

    public function test_simulacion_rechaza_cuando_no_esta_habilitada(): void
    {
        config(['prep.simulado' => false]);

        $this->expectException(RuntimeException::class);

        app(SimulacionService::class)->generarDatos($this->eleccionGub());
    }

    public function test_comandos_del_ciclo_de_simulacro(): void
    {
        $this->artisan('simulacion:generar', ['--eleccion' => 'GUB', '--municipios' => 2, '--actas-por-municipio' => 3])
            ->assertSuccessful();

        $this->artisan('simulacion:corte', ['--eleccion' => 'GUB'])->assertSuccessful();
        $this->artisan('simulacion:conciliar', ['--eleccion' => 'GUB'])->assertSuccessful();
    }

    public function test_comando_rechaza_fuera_de_simulado(): void
    {
        config(['prep.simulado' => false]);

        $this->artisan('simulacion:generar')->assertFailed();
    }

    public function test_ensayo_general_recorre_el_ciclo_completo(): void
    {
        $exit = Artisan::call('prep:ensayo-general', [
            '--eleccion' => 'GUB',
            '--municipios' => 2,
            '--actas-por-municipio' => 3,
        ]);

        $this->assertSame(0, $exit);

        $salida = Artisan::output();
        $this->assertStringContainsString('ENSAYO GENERAL: OK', $salida);
        $this->assertStringContainsString('CONCILIA', $salida);

        // El ensayo deja evidencia: un corte publicado y trazable (RD-003).
        $this->assertDatabaseCount('pub_cortes_publicacion', 1);
    }

    public function test_ensayo_general_rechaza_fuera_de_simulado(): void
    {
        config(['prep.simulado' => false]);

        $this->artisan('prep:ensayo-general')->assertFailed();
    }
}
