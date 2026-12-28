<?php

use App\Modules\ApiPublica\Http\Controllers\V1\ActaPublicadaController;
use App\Modules\ApiPublica\Http\Controllers\V1\CorteController;
use App\Modules\ApiPublica\Http\Controllers\V1\DescargaController;
use App\Modules\ApiPublica\Http\Controllers\V1\EleccionController;
use App\Modules\ApiPublica\Http\Controllers\V1\ResultadoController;
use App\Modules\Integraciones\Http\Controllers\IngestaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API pública PREP v1 (Fase 3, Gate 3)
|--------------------------------------------------------------------------
|
| API de solo lectura para el portal público, difusores oficiales e
| integraciones autorizadas (RD-073). Reglas:
|
|  - Lee EXCLUSIVAMENTE de pub (snapshot congelado + agregados + archivos);
|    cat solo aporta claves/nombres de referencia. Nunca oltp.
|  - Solo cortes en estado `publicado`.
|  - Rate limiting por throttle:api (RD-073).
|  - Integridad: hashes SHA-256 verificados antes de servir imágenes y
|    descargas (RD-070/CP-11).
|  - Versionado en la ruta (/v1); OpenAPI pendiente de ratificación del
|    contrato con difusores (notas de Fase 3).
|
| Autenticación: de momento lectura pública con rate limit; los tokens
| Sanctum para difusores se habilitarán cuando el Consejo ratifique el
| contrato de difusión (Fase 4+).
*/

Route::prefix('v1')->middleware('throttle:api')->group(function () {
    Route::get('elecciones', EleccionController::class)->name('api.v1.elecciones');

    Route::get('elecciones/{clave}/cortes', [CorteController::class, 'index'])->name('api.v1.cortes');
    Route::get('elecciones/{clave}/cortes/{corte}/resumen', [CorteController::class, 'resumen'])->name('api.v1.cortes.resumen');

    Route::get('elecciones/{clave}/resultados', ResultadoController::class)->name('api.v1.resultados');

    Route::get('elecciones/{clave}/actas/{claveActa}', [ActaPublicadaController::class, 'show'])->name('api.v1.actas.show');
    Route::get('elecciones/{clave}/actas/{claveActa}/imagen', [ActaPublicadaController::class, 'imagen'])->name('api.v1.actas.imagen');

    Route::get('elecciones/{clave}/descargas', [DescargaController::class, 'index'])->name('api.v1.descargas');
    Route::get('descargas/{archivo}', [DescargaController::class, 'descargar'])->whereNumber('archivo')->name('api.v1.descargas.download');
});

/*
|--------------------------------------------------------------------------
| Ingesta de integraciones (Fase 5, §4.9 — Gate 5)
|--------------------------------------------------------------------------
|
| Recepción segura de imágenes PREP Casilla / CRID / CATD:
|  - auth:sanctum con token de servicio (ability `ingesta`, expiración,
|    responsable — RD-056);
|  - validación en servidor (RD-011) + allowlist de orígenes (A10);
|  - idempotencia por (acta, hash): el reenvío no duplica;
|  - rate limiting por token (RD-073).
|
*/

Route::prefix('ingesta')
    ->middleware(['auth:sanctum', 'throttle:ingesta'])
    ->group(function () {
        Route::post('imagenes', [IngestaController::class, 'imagenes'])->name('api.ingesta.imagenes');
    });
