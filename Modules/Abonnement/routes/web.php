<?php

use Illuminate\Support\Facades\Route;
use Modules\Abonnement\Http\Controllers\AssociationAbonnementController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/mon-abonnement', [AssociationAbonnementController::class, 'index'])->name('abonnement.index');
    Route::post('/mon-abonnement/souscrire', [AssociationAbonnementController::class, 'souscrire'])->name('abonnement.souscrire');
});
