<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAssociationContext;
use Illuminate\Support\Facades\Route;
use Modules\Cycle\Http\Controllers\CycleController;
use Modules\Cycle\Http\Controllers\ToursController;

// Toutes les routes API du module Cycle exigent une authentification valide,
// un compte actif, un contexte d'association cohérent et les permissions dédiées.
Route::middleware(['auth:sanctum', EnsureAccountIsActive::class, EnsureAssociationContext::class])->group(function () {
    Route::get('cycles', [CycleController::class, 'index'])->middleware('permission:voir_cycles');
    Route::get('cycles/{cycle}', [CycleController::class, 'show'])->middleware('permission:voir_cycles');
    Route::post('cycles', [CycleController::class, 'store'])->middleware('permission:creer_cycle');
    Route::match(['put', 'patch'], 'cycles/{cycle}', [CycleController::class, 'update'])->middleware('permission:creer_cycle');
    Route::delete('cycles/{cycle}', [CycleController::class, 'destroy'])->middleware('permission:cloturer_cycle');

    Route::post('/cycles/{cycle}/membres', [CycleController::class, 'ajoutermembres'])->middleware('permission:creer_cycle');
    Route::put('/cycles/{cycle}/rangs', [CycleController::class, 'modifierrangs'])->middleware('permission:changer_beneficiaire');
    Route::post('/cycles/{cycle}/demarrer', [CycleController::class, 'demarrer'])->middleware('permission:demarrer_cycle');
    Route::post('/cycles/{cycle}/cloturer', [CycleController::class, 'cloturer'])->middleware('permission:cloturer_cycle');

    Route::get('/tours', [ToursController::class, 'index'])->middleware('permission:voir_cycles');
    Route::get('/tours/{tour}', [ToursController::class, 'show'])->middleware('permission:voir_cycles');
    Route::get('/cycles/{cycle}/tours', [ToursController::class, 'toursCycle'])->middleware('permission:voir_cycles');
    Route::post('/tours/{tour}/distribuer', [ToursController::class, 'distribuer'])->middleware('permission:cloturer_tour');
});
