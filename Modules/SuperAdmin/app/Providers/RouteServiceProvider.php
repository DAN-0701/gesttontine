<?php

namespace Modules\SuperAdmin\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;
use Modules\SuperAdmin\Http\Middleware\EnsureSuperAdmin;

class RouteServiceProvider extends ServiceProvider
{
    protected string $name = 'SuperAdmin';

    public function boot(): void
    {
        parent::boot();

        app('router')->aliasMiddleware('module.superadmin', EnsureSuperAdmin::class);
    }

    public function map(): void
    {
        Route::middleware('web')->group(module_path($this->name, '/routes/web.php'));
    }
}
