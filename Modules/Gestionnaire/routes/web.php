<?php

use Illuminate\Support\Facades\Route;
use Modules\Gestionnaire\Http\Controllers\AdministrationController;
use Modules\Gestionnaire\Http\Controllers\GestionnaireModuleController;
use Modules\Gestionnaire\Http\Controllers\NotificationController;

/*
 * Espace module Gestionnaire : les routes /administration/* historiques
 * restent inchangées pour la compatibilité des anciens liens et rôles.
 */
Route::prefix('modules/gestionnaire')
    ->name('module.gestionnaire.')
    ->middleware(['web', 'auth:web', 'association.context', 'module.gestionnaire', 'assistance.audit'])
    ->group(function () {
        Route::get('/', [GestionnaireModuleController::class, 'index'])->name('index');
        Route::get('/roles', [GestionnaireModuleController::class, 'roles'])->name('roles');
    });

Route::middleware(['web', 'auth:web', 'association.context', 'assistance.audit'])->group(function () {
    Route::get('/administration', [AdministrationController::class, 'index'])->name('administration.index');
    Route::post('/administration/permissions', [AdministrationController::class, 'setPermission'])->name('administration.permissions.set');
    Route::post('/administration/permissions/reset', [AdministrationController::class, 'resetPermission'])->name('administration.permissions.reset');
});

// Les notifications sont consultables par les utilisateurs (guard web)
// et par les membres connectés (guard member) depuis leurs layouts respectifs.
Route::middleware(['web', 'auth:web,member'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/liste', [NotificationController::class, 'page'])->name('notifications.page');
    Route::post('/notifications/{notification}/lue', [NotificationController::class, 'marquerLue'])->name('notifications.lue');
    Route::post('/notifications/lire-toutes', [NotificationController::class, 'marquerToutesLues'])->name('notifications.lire-toutes');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::delete('/notifications', [NotificationController::class, 'destroyAll'])->name('notifications.destroy-all');
});
