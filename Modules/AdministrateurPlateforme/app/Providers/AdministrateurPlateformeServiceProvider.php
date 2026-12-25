<?php

namespace Modules\AdministrateurPlateforme\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class AdministrateurPlateformeServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'AdministrateurPlateforme';

    protected string $nameLower = 'administrateurplateforme';

    protected array $providers = [
        RouteServiceProvider::class,
    ];
}
