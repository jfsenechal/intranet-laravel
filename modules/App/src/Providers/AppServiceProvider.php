<?php

declare(strict_types=1);

namespace AcMarche\App\Providers;

use AcMarche\App\Console\Commands\ScoutImportCommand;
use AcMarche\App\Sms\InforiusClient;
use AcMarche\App\Traits\HooksTrait;
use AcMarche\App\Traits\ModuleServiceProviderTrait;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    use HooksTrait;
    use ModuleServiceProviderTrait;

    public function register(): void
    {
        $this->registerModuleConfig();

        $this->app->scoped(InforiusClient::class, fn (): InforiusClient => InforiusClient::fromConfig());
    }

    public function boot(): void
    {
        $this->bootModule();
        $this->buttonListModules();
        $this->globalSearchBox();

        if ($this->app->runningInConsole()) {
            $this->commands([
                ScoutImportCommand::class,
            ]);
        }
    }

    protected function moduleName(): string
    {
        return 'app';
    }
}
