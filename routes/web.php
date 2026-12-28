<?php

use App\Modules\Backoffice\Http\Controllers\CoberturaController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
});

// Backoffice de operación PREP (Fase 1 — esqueleto).
// MFA exigido para roles críticos (RD-054/RD-067); el acceso por rol se
// refina con policies en Fase 2.
Route::middleware(['auth', 'verified', 'mfa'])
    ->prefix('backoffice')
    ->name('backoffice.')
    ->group(function () {
        Route::view('dashboard', 'backoffice.dashboard')->name('dashboard');
        Route::get('catalogos/cobertura', CoberturaController::class)
            ->name('catalogos.cobertura');
    });

require __DIR__.'/settings.php';
