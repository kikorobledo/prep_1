<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Actas\Models\Acta;
use App\Modules\Auditoria\Models\Auditoria;
use App\Modules\Auditoria\Models\EventoTrazabilidad;
use App\Modules\Imagenes\Models\ActaImagen;
use Database\Seeders\CatalogosMaestrosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ConstruyeActas;
use Tests\TestCase;

/**
 * Ingesta de integraciones (Fase 5, §4.9 — Gate 5).
 *
 * Aceptación del módulo: ingesta idempotente (el reenvío no duplica);
 * imagen rechazada si el hash no verifica; solo orígenes autorizados;
 * token de servicio con ability mínima y expiración (RD-056); validación
 * en servidor (RD-011) y rate limiting (RD-073).
 */
class IngestaTest extends TestCase
{
    use ConstruyeActas;
    use RefreshDatabase;

    private string $png;

    private Acta $acta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosMaestrosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);

        Storage::fake('private');

        $this->png = (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        );

        $this->acta = $this->actaEnEstado(Acta::ESTADO_ACOPIADA);
    }

    private function token(array $abilities = ['ingesta'], ?string $expiresAt = null): string
    {
        $user = User::factory()->create();

        return $user->createToken('servicio-test', $abilities, $expiresAt !== null ? Carbon::parse($expiresAt) : null)->plainTextToken;
    }

    /**
     * @return array<string, string>
     */
    private function payload(string $contenido, string $origen = 'PREP_Casilla', array $extra = []): array
    {
        return array_merge([
            'clave_acta' => $this->acta->clave_acta,
            'origen' => $origen,
            'mime' => 'image/png',
            'hash_sha256' => hash('sha256', $contenido),
            'imagen_base64' => base64_encode($contenido),
        ], $extra);
    }

    public function test_sin_token_es_401(): void
    {
        $this->postJson('/api/ingesta/imagenes', $this->payload($this->png))->assertUnauthorized();
        $this->assertSame(0, ActaImagen::query()->count());
    }

    public function test_token_sin_ability_ingesta_es_403(): void
    {
        $this->withToken($this->token(['lectura']))
            ->postJson('/api/ingesta/imagenes', $this->payload($this->png))
            ->assertForbidden();

        $this->assertSame(0, ActaImagen::query()->count());
    }

    public function test_ingesta_valida_registra_imagen_y_digitaliza(): void
    {
        $respuesta = $this->withToken($this->token())
            ->postJson('/api/ingesta/imagenes', $this->payload($this->png));

        $respuesta->assertCreated();
        $respuesta->assertJsonPath('estado', 'registrada');
        $respuesta->assertJsonPath('hash_sha256', hash('sha256', $this->png));

        $imagen = ActaImagen::query()->firstOrFail();

        $this->assertSame(1, $imagen->version);
        $this->assertTrue((bool) $imagen->es_principal);
        $this->assertSame('PREP_Casilla', $imagen->origen);
        $this->assertSame('image/png', $imagen->mime); // MIME real verificado por finfo
        $this->assertSame(hash('sha256', $this->png), $imagen->hash_sha256);

        // Objeto fuera del webroot (disk private).
        Storage::disk('private')->assertExists($imagen->objeto_ruta);

        // Cadena de custodia + auditoría + transición acopiada → digitalizada.
        $this->assertSame(1, EventoTrazabilidad::query()->where('evento', 'digitalizacion')->where('acta_id', $this->acta->id)->count());
        $this->assertSame(1, Auditoria::query()->where('accion', 'ingesta.imagen')->count());
        $this->assertSame(Acta::ESTADO_DIGITALIZADA, $this->acta->fresh()->estado);
    }

    public function test_reenvio_del_mismo_contenido_es_idempotente(): void
    {
        $payload = $this->payload($this->png);

        $this->withToken($this->token())->postJson('/api/ingesta/imagenes', $payload)->assertCreated();
        $segunda = $this->withToken($this->token())->postJson('/api/ingesta/imagenes', $payload);

        // El reenvío NO duplica: devuelve la versión existente.
        $segunda->assertOk();
        $segunda->assertJsonPath('estado', 'duplicado_ignorado');
        $this->assertSame(1, ActaImagen::query()->count());
    }

    public function test_version_explicita_ya_existente_es_idempotente(): void
    {
        $this->withToken($this->token())
            ->postJson('/api/ingesta/imagenes', $this->payload($this->png, extra: ['version' => 1]))
            ->assertCreated();

        // Mismo contenido, versión explícita repetida: idempotente.
        $this->withToken($this->token())
            ->postJson('/api/ingesta/imagenes', $this->payload($this->png, extra: ['version' => 1]))
            ->assertOk()
            ->assertJsonPath('estado', 'duplicado_ignorado');
    }

    public function test_hash_que_no_verifica_es_rechazado(): void
    {
        $payload = $this->payload($this->png);
        $payload['hash_sha256'] = str_repeat('0', 64); // hash falseo

        $respuesta = $this->withToken($this->token())
            ->postJson('/api/ingesta/imagenes', $payload);

        $respuesta->assertStatus(422);
        $respuesta->assertJsonPath('error', 'hash_no_verifica');
        $this->assertSame(0, ActaImagen::query()->count());
    }

    public function test_origen_fuera_de_allowlist_es_rechazado(): void
    {
        // CRID no está en la allowlist de orígenes (config prep.ingesta).
        $this->withToken($this->token())
            ->postJson('/api/ingesta/imagenes', $this->payload($this->png, origen: 'CRID'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('origen');

        $this->assertSame(0, ActaImagen::query()->count());
    }

    public function test_mime_falso_es_rechazado_por_finfo(): void
    {
        $contenidoFalso = 'esto-no-es-una-imagen';

        $respuesta = $this->withToken($this->token())
            ->postJson('/api/ingesta/imagenes', $this->payload($contenidoFalso));

        // El cliente declara image/png, pero finfo ve text/plain: rechazo.
        $respuesta->assertStatus(422);
        $respuesta->assertJsonPath('error', 'imagen_no_valida');
        $this->assertSame(0, ActaImagen::query()->count());
    }

    public function test_acta_inexistente_es_rechazada(): void
    {
        $payload = $this->payload($this->png);
        $payload['clave_acta'] = 'NO-EXISTE-0001';

        $this->withToken($this->token())
            ->postJson('/api/ingesta/imagenes', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('clave_acta');
    }

    public function test_token_expirado_es_401(): void
    {
        $this->withToken($this->token(expiresAt: '-1 day'))
            ->postJson('/api/ingesta/imagenes', $this->payload($this->png))
            ->assertUnauthorized();
    }

    public function test_endpoint_tiene_rate_limit(): void
    {
        $respuesta = $this->withToken($this->token())
            ->postJson('/api/ingesta/imagenes', $this->payload($this->png));

        $respuesta->assertCreated();
        $respuesta->assertHeader('X-RateLimit-Limit'); // RD-073
    }
}
