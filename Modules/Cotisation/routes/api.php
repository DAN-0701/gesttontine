<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAssociationContext;
use Illuminate\Support\Facades\Route;
use Modules\Cotisation\Http\Controllers\CotisationController;

Route::middleware(['auth:sanctum', EnsureAccountIsActive::class, EnsureAssociationContext::class, 'permission:voir_cotisations'])->prefix('v1')->group(function () {
    Route::apiResource('cotisations', CotisationController::class)->only(['index', 'show'])->names('api.cotisation');
});
