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
use ZipArchive;

/**
 * Paquete Formato 18.5 (Fase 3, CP-11):
 *  - nomenclatura oficial de archivos;
 *  - CSV (BOM UTF-8/CRLF), LEEME con marca de datos simulados, ZIP válido;
 *  - hash SHA-256 por archivo y hash de paquete verificables (RD-070).
 */
class Exportacion185Test extends TestCase
{
    use ConstruyeActas;
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    private PublicacionService $publicacion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);

        Storage::fake('private');

        $this->publicacion = app(PublicacionService::class);
    }

    private function corteGub(): CortePublicacion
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
            'datos' => ['votos' => [(string) $op->id => 10], 'no_registradas' => 1, 'nulos' => 2],
            'estado' => 'enviada',
            'fecha_hora' => now(),
        ]);

        return $this->publicacion->ejecutarCorte($eleccion);
    }

    public function test_genera_csv_leeme_y_zip_con_hashes_verificables(): void
    {
        $corte = $this->corteGub();

        $archivos = ArchivoPublicado::query()->where('corte_id', $corte->id)->get();

        $this->assertSame(4, $archivos->count());

        $tipos = $archivos->pluck('tipo')->sort()->values()->all();
        $this->assertSame(['csv_actas', 'csv_candidaturas', 'leeme', 'zip'], $tipos);

        $disk = Storage::disk('private');

        foreach ($archivos as $archivo) {
            $this->assertTrue($disk->exists($archivo->ruta), "Falta objeto: {$archivo->ruta}");

            $contenido = (string) $disk->get($archivo->ruta);

            // Hash por archivo verificable (RD-070).
            $this->assertSame(hash('sha256', $contenido), $archivo->hash_sha256);
            $this->assertSame(strlen($contenido), $archivo->tamano_bytes);
        }

        // El hash de paquete del corte es el del ZIP.
        $zip = $archivos->firstWhere('tipo', 'zip');
        $this->assertNotNull($zip);
        $this->assertSame($zip->hash_sha256, $corte->hash_paquete);
        $this->assertStringEndsWith('_PREP_GUB_MICH.zip', $zip->nombre_oficial);
        $this->assertStringStartsWith($corte->etiqueta.'_', $zip->nombre_oficial);
    }

    public function test_zip_es_valido_y_contiene_las_tres_piezas(): void
    {
        $corte = $this->corteGub();

        $zip = ArchivoPublicado::query()
            ->where('corte_id', $corte->id)
            ->where('tipo', 'zip')
            ->firstOrFail();

        $bytes = (string) Storage::disk('private')->get($zip->ruta);

        $temp = tempnam(sys_get_temp_dir(), 'prep_test_zip_');
        file_put_contents($temp, $bytes);

        $abierto = new ZipArchive;
        $this->assertTrue($abierto->open($temp) === true, 'El ZIP no abre.');

        $nombres = [];

        for ($i = 0; $i < $abierto->numFiles; $i++) {
            $nombres[] = (string) $abierto->getNameIndex($i);
        }

        $abierto->close();
        unlink($temp);

        sort($nombres);

        $this->assertCount(3, $nombres);
        $this->assertContains('LEEME.txt', $nombres);
        $this->assertNotEmpty(preg_grep('/_ACTAS\.csv$/', $nombres));
        $this->assertNotEmpty(preg_grep('/_CANDIDATURAS\.csv$/', $nombres));
    }

    public function test_csv_de_actas_lleva_bom_encabezado_y_regla_contabilizada(): void
    {
        $corte = $this->corteGub();

        $csv = ArchivoPublicado::query()
            ->where('corte_id', $corte->id)
            ->where('tipo', 'csv_actas')
            ->firstOrFail();

        $contenido = (string) Storage::disk('private')->get($csv->ruta);

        // BOM UTF-8 + CRLF (convención 18.5 provisional).
        $this->assertStringStartsWith("\xEF\xBB\xBF", $contenido);
        $this->assertStringContainsString("\r\n", $contenido);

        $lineas = explode("\r\n", trim($this->quitarBom($contenido)));
        $encabezado = $lineas[0];

        foreach (['CLAVE_ACTA', 'CONTABILIZADA', 'TOTAL_VOTOS_CALCULADO', 'NO_REGISTRADAS', 'NULOS', 'SIMULADO'] as $campo) {
            $this->assertStringContainsString($campo, $encabezado);
        }

        $this->assertStringContainsString('VOTOS_9001', $encabezado);

        // Fila del acta: contabilizada (campo 8) + total calculado 13 (10+1+2).
        $campos = explode(',', $lineas[1]);
        $this->assertSame('1', $campos[8]);
        $this->assertSame('13', $campos[9]);
    }

    public function test_leeme_marca_datos_simulados_y_reglas(): void
    {
        $this->corteGub();

        $leeme = ArchivoPublicado::query()->where('tipo', 'leeme')->firstOrFail();
        $contenido = (string) Storage::disk('private')->get($leeme->ruta);

        $this->assertStringContainsString('SIMULADO', $contenido);
        $this->assertStringContainsString('DATOS DE PRUEBA', $contenido);
        $this->assertStringContainsString('CONTABILIZADA=1', $contenido);
        $this->assertStringContainsString('truncados', $contenido);
        $this->assertStringContainsString('SHA-256', $contenido);
    }

    private function quitarBom(string $csv): string
    {
        return str_starts_with($csv, "\xEF\xBB\xBF") ? substr($csv, 3) : $csv;
    }
}
