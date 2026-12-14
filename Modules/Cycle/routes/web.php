<?php

use Illuminate\Support\Facades\Route;
use Modules\Cycle\Http\Controllers\CycleController;
use Modules\Cycle\Http\Controllers\ToursController;

Route::middleware(['web', 'auth:web', 'association.context', 'assistance.audit'])->group(function () {
    // Le tableau de bord montre les cycles : accessible uniquement aux
    // utilisateurs autorisés à consulter les cycles.
    Route::get('/dashboard', [CycleController::class, 'dashboard'])
        ->middleware('permission:voir_cycles')
        ->name('dashboard');

    // Actions de gestion (create/store/edit/update/destroy) : leurs contrôleurs
    // vérifient déjà les permissions d'action précises.
    Route::resource('cycles', CycleController::class)->except(['index', 'show']);

    // Consultation des cycles et du tableau matriciel.
    Route::middleware('permission:voir_cycles')->group(function () {
        Route::get('/cycles', [CycleController::class, 'index'])->name('cycles.index');
        Route::get('/cycles/{cycle}', [CycleController::class, 'show'])->name('cycles.show');
        Route::get('/cycles/{cycle}/tableau', [CycleController::class, 'show'])->name('cycles.tableau');

        Route::get('/tours', [ToursController::class, 'index']);
        Route::get('/tours/{tour}', [ToursController::class, 'show']);
        Route::get('/cycles/{cycle}/tours', [ToursController::class, 'toursCycle']);
    });

    Route::post('/cycles/{cycle}/membres', [CycleController::class, 'ajoutermembres'])->name('cycles.ajouterMembres');

    Route::put('/cycles/{cycle}/rangs', [CycleController::class, 'modifierrangs'])->name('cycles.modifierRangs');

    Route::post('/cycles/{cycle}/demarrer', [CycleController::class, 'demarrer'])->name('cycles.demarrer');

    Route::post('/cycles/{cycle}/cloturer', [CycleController::class, 'cloturer'])->name('cycles.cloturer');
    Route::post('/cycles/{cycle}/tours/{tour}/cloturer', [CycleController::class, 'cloturerTour'])->name('cycles.tours.cloturer');
    Route::post('/cycles/{cycle}/tours/{tour}/cloture-forcee', [CycleController::class, 'clotureForceeTour'])->name('cycles.tours.clotureForcee');
    Route::post('/cycles/{cycle}/membres/{membre}/swap-rang', [CycleController::class, 'swapRangMembre'])->name('cycles.membres.swapRang');

    Route::post('/tours/{tour}/distribuer', [ToursController::class, 'distribuer'])->name('tours.distribuer');
});
