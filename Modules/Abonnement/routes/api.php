<?php

use Illuminate\Support\Facades\Route;
use Modules\Abonnement\Http\Controllers\AbonnementController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('abonnements', AbonnementController::class)->names('abonnement');
});
