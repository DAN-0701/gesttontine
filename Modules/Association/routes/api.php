<?php

use Illuminate\Support\Facades\Route;
use Modules\Association\Http\Controllers\AssociationController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('associations', AssociationController::class)->names('association');
});
