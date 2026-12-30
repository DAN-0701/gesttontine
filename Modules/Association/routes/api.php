<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAssociationContext;
use Illuminate\Support\Facades\Route;
use Modules\Association\Http\Controllers\AssociationController;

Route::middleware(['auth:sanctum', EnsureAccountIsActive::class, EnsureAssociationContext::class])->prefix('v1')->group(function () {
    Route::apiResource('associations', AssociationController::class)->names('association');
});
