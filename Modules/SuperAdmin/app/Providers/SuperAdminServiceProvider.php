<?php

namespace Modules\SuperAdmin\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class SuperAdminServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'SuperAdmin';

    protected string $nameLower = 'superadmin';

    protected array $providers = [
        RouteServiceProvider::class,
    ];
}
