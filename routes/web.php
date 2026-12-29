<?php

use App\Modules\Backoffice\Http\Controllers\AcopioController;
use App\Modules\Backoffice\Http\Controllers\ActaDetalleController;
use App\Modules\Backoffice\Http\Controllers\ActasIndexController;
use App\Modules\Backoffice\Http\Controllers\CapturaController;
use App\Modules\Backoffice\Http\Controllers\CoberturaController;
use App\Modules\Backoffice\Http\Controllers\CotejoController;
use App\Modules\Backoffice\Http\Controllers\ImagenController;
use App\Modules\Backoffice\Http\Controllers\IncidenciaController;
use App\Modules\Backoffice\Http\Controllers\PublicacionController;
use App\Modules\Backoffice\Http\Controllers\SaludController;
use App\Modules\Backoffice\Http\Controllers\ValidacionController;
use App\Modules\Portal\Http\Controllers\ActasPortalController;
use App\Modules\Portal\Http\Controllers\CortesPortalController;
use App\Modules\Portal\Http\Controllers\GuiaController;
use App\Modules\Portal\Http\Controllers\PortalController;
use App\Modules\Portal\Http\Controllers\ResultadosController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

// Portal público de resultados (Fase 4, Gate 4).
// Lee exclusivamente de pub (PortalService) + objetos verificados de la API
// pública (imágenes y descargas 18.5). Sin autenticación; rate limiting
// (RD-073) y cabeceras de seguridad (RD-074).
Route::prefix('portal')
    ->name('portal.')
    ->middleware('throttle:60,1')
    ->group(function () {
        Route::get('/', PortalController::class)->name('inicio');
        Route::get('guia', GuiaController::class)->name('guia');

        Route::get('elecciones/{clave}/resultados', ResultadosController::class)->name('resultados');
        Route::get('elecciones/{clave}/actas', [ActasPortalController::class, 'index'])->name('actas.index');
        Route::get('elecciones/{clave}/actas/{claveActa}', [ActasPortalController::class, 'show'])->name('actas.show');
        Route::get('elecciones/{clave}/cortes', CortesPortalController::class)->name('cortes');
    });

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
});

// Backoffice de operación PREP (Fase 2 — núcleo operativo).
// MFA exigido para roles críticos (RD-054/RD-067); acceso por permiso
// (trait AutorizaPermisos) y separación de funciones (RD-005/RD-068).
Route::middleware(['auth', 'verified', 'mfa'])
    ->prefix('backoffice')
    ->name('backoffice.')
    ->group(function () {
        Route::view('dashboard', 'backoffice.dashboard')->name('dashboard');
        Route::get('catalogos/cobertura', CoberturaController::class)->name('catalogos.cobertura');

        // Actas y ciclo de vida.
        Route::get('actas', ActasIndexController::class)->name('actas.index');
        Route::get('actas/{acta}', ActaDetalleController::class)->name('actas.detalle');
        Route::post('actas/{acta}/cotejo', [CotejoController::class, 'store'])->name('actas.cotejo');

        // Acopio CATD y digitalización.
        Route::get('acopio', [AcopioController::class, 'formulario'])->name('acopio.formulario');
        Route::post('acopio', [AcopioController::class, 'guardar'])->name('acopio.guardar');
        Route::post('actas/{acta}/imagen', [ImagenController::class, 'store'])->name('actas.imagen.store');
        Route::get('actas/{acta}/imagen/{imagen}', [ImagenController::class, 'show'])->name('actas.imagen.show');

        // Captura redundante (ciega en intentos 2 y 3).
        Route::get('captura', [CapturaController::class, 'cola'])->name('captura.cola');
        Route::get('captura/{acta}', [CapturaController::class, 'formulario'])->name('captura.formulario');
        Route::post('captura/{acta}', [CapturaController::class, 'guardar'])->name('captura.guardar');

        // Validación de discrepancias.
        Route::get('validacion', [ValidacionController::class, 'cola'])->name('validacion.cola');
        Route::get('validacion/{acta}', [ValidacionController::class, 'detalle'])->name('validacion.detalle');
        Route::post('validacion/{acta}', [ValidacionController::class, 'resolver'])->name('validacion.resolver');

        // Incidencias.
        Route::get('incidencias', [IncidenciaController::class, 'index'])->name('incidencias.index');
        Route::post('incidencias', [IncidenciaController::class, 'store'])->name('incidencias.store');
        Route::post('incidencias/{incidencia}/resolver', [IncidenciaController::class, 'resolver'])->name('incidencias.resolver');

        // Publicación y cortes (Fase 3, Gate 3).
        Route::get('publicacion', PublicacionController::class)->name('publicacion.index');
        Route::post('publicacion', [PublicacionController::class, 'generar'])->name('publicacion.generar');
        Route::post('publicacion/conciliar/{corte}', [PublicacionController::class, 'conciliar'])->name('publicacion.conciliar');
        Route::get('publicacion/archivos/{archivo}', [PublicacionController::class, 'descargar'])->name('publicacion.descargar');

        // Salud del sistema — dashboard de jornada (Fase 6, §4.11).
        Route::get('salud', SaludController::class)->name('salud');
    });

require __DIR__.'/settings.php';
