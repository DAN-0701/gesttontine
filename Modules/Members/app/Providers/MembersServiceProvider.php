<?php

namespace Modules\Members\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Members\Services\Ocr\FakeOcrEngine;
use Modules\Members\Services\Ocr\OcrEngineInterface;
use Modules\Members\Services\Ocr\TesseractOcrEngine;

class MembersServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        parent::register();

        $this->app->singleton(OcrEngineInterface::class, function () {
            if (config('ocr.driver') === 'fake') {
                return new FakeOcrEngine;
            }

            return new TesseractOcrEngine;
        });
    }
    /**
     * The name of the module.
     */
    protected string $name = 'Members';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'members';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    // protected array $commands = [];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    /**
     * Define module schedules.
     * 
     * @param $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }
}
