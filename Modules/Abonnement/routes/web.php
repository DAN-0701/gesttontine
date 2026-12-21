<?php

use Illuminate\Support\Facades\Route;
use Modules\Abonnement\Http\Controllers\AssociationAbonnementController;

Route::middleware(['auth', 'verified', 'association.context', 'assistance.audit'])->group(function () {
    Route::get('/mon-abonnement', [AssociationAbonnementController::class, 'index'])->name('abonnement.index');
    Route::post('/mon-abonnement/souscrire', [AssociationAbonnementController::class, 'souscrire'])->name('abonnement.souscrire');
    Route::get('/mon-abonnement/justificatif/{souscription}', [AssociationAbonnementController::class, 'justificatif'])->name('abonnement.justificatif');
});
