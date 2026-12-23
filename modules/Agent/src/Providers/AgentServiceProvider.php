<?php

declare(strict_types=1);

namespace AcMarche\Agent\Providers;

use AcMarche\Agent\Console\Commands\PruneProfilesCommand;
use AcMarche\Agent\Console\Commands\SyncFoldersCommand;
use AcMarche\Agent\Console\Commands\SyncMailboxesCommand;
use AcMarche\Agent\Documentation\Documentation;
use AcMarche\Agent\Documentation\ImageStore;
use AcMarche\App\Traits\ModuleServiceProviderTrait;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;

final class AgentServiceProvider extends ServiceProvider
{
    use ModuleServiceProviderTrait;

    public static int $module_id = 40;

    public function register(): void
    {
        $this->registerModuleConfig();
        $this->app->scoped(Documentation::class, fn (): Documentation => new Documentation(Storage::disk('knowledge-base')));
        $this->app->scoped(ImageStore::class, fn (): ImageStore => new ImageStore(Storage::disk('knowledge-base')));

    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                PruneProfilesCommand::class,
                SyncFoldersCommand::class,
                SyncMailboxesCommand::class,
            ]);
        }

        $this->bootModule();
    }

    protected function moduleName(): string
    {
        return 'agent';
    }
}
