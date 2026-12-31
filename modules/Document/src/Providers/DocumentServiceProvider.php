<?php

declare(strict_types=1);

namespace AcMarche\Document\Providers;

use AcMarche\App\Search\GlobalSearch;
use AcMarche\App\Traits\ModuleServiceProviderTrait;
use AcMarche\Document\Search\DocumentSearchProvider;
use Illuminate\Support\ServiceProvider;

final class DocumentServiceProvider extends ServiceProvider
{
    use ModuleServiceProviderTrait;

    public static int $module_id = 9;

    public function register(): void
    {
        $this->registerModuleConfig();

        $this->app->tag([DocumentSearchProvider::class], GlobalSearch::PROVIDERS_TAG);
    }

    public function boot(): void
    {
        $this->bootModule();
    }

    protected function moduleName(): string
    {
        return 'document';
    }
}
