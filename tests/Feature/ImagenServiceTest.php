<?php

namespace Tests\Feature;

use App\Modules\Actas\Models\Acta;
use App\Modules\Imagenes\Exceptions\ImagenNoValidaException;
use App\Modules\Imagenes\Models\ActaImagen;
use App\Modules\Imagenes\Services\ImagenService;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ConstruyeActas;
use Tests\Support\CreaUsuariosOperativos;
use Tests\TestCase;

/**
 * Imágenes de acta (RD-015/RD-070, DB-05): hash SHA-256 por imagen real,
 * almacenamiento fuera del webroot, versionado, verificación de integridad y
 * validación de carga segura.
 */
class ImagenServiceTest extends TestCase
{
    use ConstruyeActas;
    use CreaUsuariosOperativos;
    use RefreshDatabase;

    private ImagenService $imagenes;

    /** PNG 1x1 real (finfo lo reconoce como image/png). */
    private function pngValido(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);

        Storage::fake('private');

        $this->imagenes = app(ImagenService::class);
    }

    private function actaAcopiada(): Acta
    {
        return $this->actaEnEstado(Acta::ESTADO_ACOPIADA);
    }

    public function test_registra_imagen_con_hash_y_transiciona_a_digitalizada(): void
    {
        $acta = $this->actaAcopiada();
        $actor = $this->usuarioOperativo('coordinacion_operacion');

        $imagen = $this->imagenes->registrar(
            acta: $acta,
            archivo: UploadedFile::fake()->createWithContent('acta.png', $this->pngValido(), 'image/png'),
            actor: $actor,
        );

        // Hash SHA-256 de la imagen REAL (DB-05).
        $this->assertSame(hash('sha256', $this->pngValido()), $imagen->hash_sha256);
        $this->assertSame(1, $imagen->version);
        $this->assertTrue($imagen->es_principal);
        $this->assertSame('CATD', $imagen->origen);

        // Almacenado fuera del webroot (disk private).
        Storage::disk('private')->assertExists($imagen->objeto_ruta);
        $this->assertStringStartsWith('actas/', $imagen->objeto_ruta);
        $this->assertStringNotContainsString('public', $imagen->objeto_ruta);

        // Transición del acta y cadena de custodia.
        $this->assertSame(Acta::ESTADO_DIGITALIZADA, $acta->fresh()->estado);
        $this->assertDatabaseHas('oltp_eventos_trazabilidad', [
            'acta_id' => $acta->id,
            'imagen_id' => $imagen->id,
            'evento' => 'digitalizacion',
        ]);
    }

    public function test_versiones_incrementan_con_unica_principal(): void
    {
        $acta = $this->actaAcopiada();

        $v1 = $this->imagenes->registrar(
            acta: $acta,
            archivo: UploadedFile::fake()->createWithContent('a.png', $this->pngValido(), 'image/png'),
        );

        $v2 = $this->imagenes->registrar(
            acta: $acta,
            archivo: UploadedFile::fake()->createWithContent('b.png', $this->pngValido().'x', 'image/png'),
        );

        $this->assertSame(2, $v2->version);
        $this->assertFalse($v2->es_principal);
        $this->assertTrue($v1->fresh()->es_principal);
        $this->assertSame(2, ActaImagen::query()->where('acta_id', $acta->id)->count());
    }

    public function test_verificacion_de_integridad(): void
    {
        $acta = $this->actaAcopiada();

        $imagen = $this->imagenes->registrar(
            acta: $acta,
            archivo: UploadedFile::fake()->createWithContent('acta.png', $this->pngValido(), 'image/png'),
        );

        $this->assertTrue($this->imagenes->verificar($imagen));

        // Compromiso del objeto almacenado: el hash ya no verifica (CP-10/RD-070).
        Storage::disk('private')->put($imagen->objeto_ruta, 'CONTENIDO COMPROMETIDO');

        $this->assertFalse($this->imagenes->verificar($imagen->fresh()));
    }

    public function test_mime_invalido_es_rechazado_aunque_el_nombre_parezca_imagen(): void
    {
        $acta = $this->actaAcopiada();

        // RD-015: el MIME se valida con finfo sobre el contenido real, no con
        // la extensión ni el tipo declarado por el cliente.
        $this->expectException(ImagenNoValidaException::class);

        $this->imagenes->registrar(
            acta: $acta,
            archivo: UploadedFile::fake()->createWithContent('acta.png', '<?php system("rm -rf /");', 'image/png'),
        );
    }

    public function test_tamano_excedido_es_rechazado(): void
    {
        config(['prep.imagenes_actas.max_bytes' => 16]);

        $acta = $this->actaAcopiada();

        $this->expectException(ImagenNoValidaException::class);

        $this->imagenes->registrar(
            acta: $acta,
            archivo: UploadedFile::fake()->createWithContent('grande.png', $this->pngValido(), 'image/png'),
        );
    }

    public function test_ruta_absoluta_fuera_del_webroot(): void
    {
        $acta = $this->actaAcopiada();

        $imagen = $this->imagenes->registrar(
            acta: $acta,
            archivo: UploadedFile::fake()->createWithContent('acta.png', $this->pngValido(), 'image/png'),
        );

        $ruta = $this->imagenes->rutaAbsoluta($imagen);

        $this->assertFileExists($ruta);
        $this->assertStringContainsString('storage', $ruta);
        $this->assertStringNotContainsString('public', $ruta);
    }
}
