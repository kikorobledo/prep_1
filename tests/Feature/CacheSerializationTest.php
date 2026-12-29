<?php

namespace Tests\Feature;

use App\Modules\Catalogos\Models\Eleccion;
use Carbon\CarbonInterface;
use Database\Seeders\CatalogosMaestrosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Serialización de caché (store database/redis de producción).
 *
 * Regresión de un bug latente de Fase 4: con el default seguro de Laravel 13
 * (`serializable_classes => false`) el store `database`/`redis` devuelve
 * __PHP_Incomplete_Class en cada ACIERTO de caché — el portal y la API
 * pública fallaban (500) a partir de la segunda petición. La whitelist de
 * config/cache.php autoriza solo las clases de datos que se cachean
 * (PortalService + API v1), conservando la protección anti gadget-chain.
 */
class CacheSerializationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // El store real de desarrollo/producción (phpunit usa array por
        // defecto, que no serializa y ocultaba el fallo).
        config(['cache.default' => 'database']);

        Cache::clear();

        $this->seed(CatalogosMaestrosSeeder::class);
    }

    public function test_un_modelo_cacheado_se_recupera_como_instancia_real(): void
    {
        $eleccion = Eleccion::query()->where('clave', 'GUB')->firstOrFail();

        Cache::remember('test:eleccion', 60, fn (): Eleccion => $eleccion);
        $recuperado = Cache::get('test:eleccion');

        $this->assertInstanceOf(Eleccion::class, $recuperado);
        $this->assertSame($eleccion->id, $recuperado->id);
        $this->assertSame('GUB', $recuperado->clave);
    }

    public function test_colecciones_con_fechas_son_serealizables(): void
    {
        $ahora = now();

        Cache::remember('test:coleccion', 60, fn (): Collection => collect(['ahora' => $ahora, 'n' => 3]));
        $recuperado = Cache::get('test:coleccion');

        $this->assertInstanceOf(Collection::class, $recuperado);
        // Carbon 3 serializa `now()` como CarbonImmutable; ambas variantes
        // están en la whitelist y cumplen CarbonInterface.
        $this->assertInstanceOf(CarbonInterface::class, $recuperado['ahora']);
        $this->assertSame(3, $recuperado['n']);
    }

    public function test_coleccion_de_modelos_con_relaciones(): void
    {
        $eleccion = Eleccion::query()->where('clave', 'GUB')->firstOrFail();

        Cache::remember('test:modelos', 60, fn () => Eleccion::query()->where('activa', true)->get());
        $recuperado = Cache::get('test:modelos');

        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Collection::class, $recuperado);
        $this->assertInstanceOf(Eleccion::class, $recuperado->first());
    }

    public function test_clases_fuera_de_la_whitelist_no_se_deserializan(): void
    {
        // Protección anti gadget-chain: una clase arbitraria NO autorizada
        // debe llegar como __PHP_Incomplete_Class, no como instancia.
        $objeto = new \stdClass;

        Cache::remember('test:objeto', 60, fn (): \stdClass => $objeto);
        $recuperado = Cache::get('test:objeto');

        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, $recuperado);
    }
}
