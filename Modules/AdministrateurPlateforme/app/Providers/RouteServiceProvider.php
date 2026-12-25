<?php

namespace Modules\AdministrateurPlateforme\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;
use Modules\AdministrateurPlateforme\Http\Middleware\EnsurePlatformAdmin;

class RouteServiceProvider extends ServiceProvider
{
    protected string $name = 'AdministrateurPlateforme';

    public function boot(): void
    {
        parent::boot();

        app('router')->aliasMiddleware('module.platform_admin', EnsurePlatformAdmin::class);
    }

    public function map(): void
    {
        Route::middleware('web')->group(module_path($this->name, '/routes/web.php'));
    }
}
