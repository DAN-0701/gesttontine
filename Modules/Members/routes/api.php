<?php

use App\Http\Middleware\EnsureAccountIsActive;
use Illuminate\Support\Facades\Route;
use Modules\Members\Http\Controllers\MembersController;

// L'API membres n'est jamais publique : elle exige un compte plateforme authentifié,
// actif et autorisé à consulter les membres de son association.
Route::middleware(['auth:sanctum', EnsureAccountIsActive::class, 'permission:voir_membres'])->group(function () {
    Route::resource('members', MembersController::class);
});
