<?php

declare(strict_types=1);

namespace AcMarche\Hrm\Providers;

use AcMarche\App\Traits\ModuleServiceProviderTrait;
use AcMarche\Hrm\Console\Commands\CheckUploadedFilesCommand;
use AcMarche\Hrm\Console\Commands\ExpireNewHiresCommand;
use AcMarche\Hrm\Console\Commands\PurgeCommand;
use AcMarche\Hrm\Console\Commands\RelocateUploadedFilesCommand;
use AcMarche\Hrm\Console\Commands\ReminderCommand;
use AcMarche\Hrm\Console\Commands\SmsReminderCommand;
use AcMarche\Hrm\Console\Commands\SyncEmployeeCommand;
use AcMarche\Hrm\Console\Commands\WrapRichTextCommand;
use AcMarche\Hrm\Enums\RolesEnum;
use AcMarche\Hrm\Services\GuichetCitoyenClient;
use AcMarche\Hrm\Services\SpontaneousApplicationRepository;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class HrmServiceProvider extends ServiceProvider
{
    use ModuleServiceProviderTrait;

    public static int $module_id = 6;

    public function register(): void
    {
        $this->registerModuleConfig();
        $this->app->scoped(GuichetCitoyenClient::class, static fn (): GuichetCitoyenClient => GuichetCitoyenClient::fromConfig());
        $this->app->scoped(SpontaneousApplicationRepository::class, static fn (): SpontaneousApplicationRepository => SpontaneousApplicationRepository::fromConfig());
    }

    public function boot(): void
    {
        // Register commands
        if ($this->app->runningInConsole()) {
            $this->commands([
                CheckUploadedFilesCommand::class,
                ExpireNewHiresCommand::class,
                PurgeCommand::class,
                RelocateUploadedFilesCommand::class,
                ReminderCommand::class,
                SmsReminderCommand::class,
                SyncEmployeeCommand::class,
                WrapRichTextCommand::class,
            ]);
        }
        $this->bootModule();
        $this->registerPolicies();
    }

    protected function moduleName(): string
    {
        return 'hrm';
    }

    /**
     * Register the policies for the module.
     */
    private function registerPolicies(): void
    {
        Gate::define('hrm-administrator', function (User $user): bool {
            if ($user->isAdministrator()) {
                return true;
            }

            return $user->hasRole(RolesEnum::ROLE_GRH_ADMIN->value);
        });

        Gate::define('hrm-director', function (User $user): bool {
            if ($user->isAdministrator()) {
                return true;
            }

            return $user->hasOneOfThisRoles([
                RolesEnum::ROLE_GRH_DIRECTION->value,
            ]);
        });
    }
}
