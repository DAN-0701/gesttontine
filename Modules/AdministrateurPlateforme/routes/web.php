<?php

use Illuminate\Support\Facades\Route;
use Modules\AdministrateurPlateforme\Http\Controllers\AdministrateurPlateformeController;

/*
 * Espace module AdministrateurPlateforme : distinct de /super-admin/*, qui
 * demeure réservé au Super Admin et conserve ses routes historiques.
 */
Route::get('/administrateur-plateforme', function () {
    $user = auth('web')->user();

    return redirect($user ? $user->homePath() : '/login');
})->middleware(['auth:web', 'module.platform_admin', 'assistance.audit'])
    ->name('platform_admin.dashboard');

Route::prefix('modules/administrateur-plateforme')
    ->name('module.administrateurplateforme.')
    ->middleware(['auth:web', 'module.platform_admin', 'assistance.audit'])
    ->group(function () {
        Route::get('/', [AdministrateurPlateformeController::class, 'index'])->name('index');
        Route::get('/associations', [AdministrateurPlateformeController::class, 'listeAssociations'])->name('associations');
    });
