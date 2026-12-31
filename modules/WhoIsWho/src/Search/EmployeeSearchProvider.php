<?php

declare(strict_types=1);

namespace AcMarche\WhoIsWho\Search;

use AcMarche\App\Search\GlobalSearchHit;
use AcMarche\App\Search\ScoutSearchProvider;
use AcMarche\Hrm\Models\Employee;
use AcMarche\WhoIsWho\Filament\Resources\Employees\EmployeeResource;
use AcMarche\WhoIsWho\Repository\EmployeeRepository;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends ScoutSearchProvider<Employee>
 */
final class EmployeeSearchProvider extends ScoutSearchProvider
{
    public function label(): string
    {
        return 'Qui est qui';
    }

    public function icon(): string
    {
        return 'heroicon-o-user-group';
    }

    protected function model(): string
    {
        return Employee::class;
    }

    /**
     * The directory's own rules: active agents only, never the non-person records.
     */
    protected function visibleQuery(?User $user): Builder
    {
        return EmployeeRepository::activeAgentsQuery();
    }

    /**
     * @param  Employee  $record
     */
    protected function toHit(Model $record): GlobalSearchHit
    {
        $description = collect([
            $record->job_title,
            $record->activeContracts->pluck('service.name')->filter()->unique()->implode(', '),
        ])->filter()->implode(' — ');

        return new GlobalSearchHit(
            title: mb_trim($record->last_name.' '.$record->first_name),
            url: EmployeeResource::getUrl('view', ['record' => $record], panel: 'who-is-who-panel'),
            description: $description !== '' ? $description : null,
        );
    }
}
