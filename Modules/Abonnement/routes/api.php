<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAssociationContext;
use Illuminate\Support\Facades\Route;
use Modules\Abonnement\Http\Controllers\AbonnementController;

Route::middleware(['auth:sanctum', EnsureAccountIsActive::class, EnsureAssociationContext::class])->prefix('v1')->group(function () {
    Route::apiResource('abonnements', AbonnementController::class)->names('abonnement');
});
