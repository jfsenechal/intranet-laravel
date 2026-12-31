<?php

declare(strict_types=1);

namespace AcMarche\WhoIsWho\Providers;

use AcMarche\App\Search\GlobalSearch;
use AcMarche\App\Traits\ModuleServiceProviderTrait;
use AcMarche\WhoIsWho\Search\EmployeeSearchProvider;
use Illuminate\Support\ServiceProvider;

final class WhoIsWhoServiceProvider extends ServiceProvider
{
    use ModuleServiceProviderTrait;

    public static int $module_id = 42;

    public function register(): void
    {
        $this->registerModuleConfig();

        $this->app->tag([EmployeeSearchProvider::class], GlobalSearch::PROVIDERS_TAG);
    }

    public function boot(): void
    {
        // Register commands
        if ($this->app->runningInConsole()) {
            $this->commands([

            ]);
        }
        $this->bootModule();
    }

    protected function moduleName(): string
    {
        return 'who-is-who';
    }
}
