<?php

use Illuminate\Support\Facades\Route;
use Modules\SuperAdmin\Http\Controllers\SuperAdminModuleController;

/*
 * Espace module SuperAdmin : les routes historiques /super-admin/* restent
 * inchangées dans routes/web.php pour la compatibilité des anciens liens.
 */
Route::prefix('modules/super-admin')
    ->name('module.superadmin.')
    ->middleware(['auth:web', 'module.superadmin', 'assistance.audit'])
    ->group(function () {
        Route::get('/', [SuperAdminModuleController::class, 'index'])->name('index');
    });
