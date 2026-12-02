<?php

use Illuminate\Support\Facades\Route;
use Modules\Association\Http\Controllers\AssociationController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('associations', AssociationController::class)->names('association');
});
