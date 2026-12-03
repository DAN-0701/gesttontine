<?php

use Illuminate\Support\Facades\Route;
use Modules\Abonnement\Http\Controllers\AbonnementController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('abonnements', AbonnementController::class)->names('abonnement');
});
