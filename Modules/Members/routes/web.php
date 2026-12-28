<?php

use Illuminate\Support\Facades\Route;
use Modules\Members\Http\Controllers\MembersController;

Route::middleware(['web', 'auth:web', 'association.context', 'assistance.audit'])->group(function () {
    Route::get('/members/template', [MembersController::class, 'template'])->name('members.template');
    Route::post('/members/import', [MembersController::class, 'import'])->name('members.import');
    Route::post('/members/{member}/toggle-statut', [MembersController::class, 'toggleStatut'])->name('members.toggle-statut');
    Route::post('/members/{member}/statut', [MembersController::class, 'updateStatut'])->name('members.update-statut');
    Route::post('/members/{member}/categorie', [MembersController::class, 'updateCategorie'])->name('members.update-categorie');
    Route::post('/members/{member}/documents/verifier', [MembersController::class, 'verifyDocument'])->name('members.documents.verify');
    Route::get('/members/{member}/documents/{document}/{side}', [MembersController::class, 'downloadDocument'])
        ->whereIn('side', ['recto', 'verso'])
        ->name('members.documents.download');

    Route::resource('members', MembersController::class)->names('members');
    Route::resource('membres', MembersController::class)->names('membres');
});
