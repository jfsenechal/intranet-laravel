<?php

declare(strict_types=1);

namespace AcMarche\Mileage\Filament\Resources\Users\Pages;

use AcMarche\Mileage\Filament\Resources\Users\UserResource;
use AcMarche\Mileage\Models\PersonalInformation;
use AcMarche\Mileage\Providers\MileageServiceProvider;
use AcMarche\Mileage\Service\PersonalInformationService;
use AcMarche\Security\Handler\ModuleHandler;
use AcMarche\Security\Models\Module;
use AcMarche\Security\Repository\ModuleRepository;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Override;

final class EditUser extends EditRecord
{
    #[Override]
    protected static string $resource = UserResource::class;

    public function getTitle(): string
    {
        return 'Modification de '.$this->record->fullNameAsString();
    }

    /**
     * The omnium and college date live in `personal_information`, not on the user.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $personalInformation = PersonalInformation::where('username', $this->record->username)->first();

        $data['college_trip_date'] = $personalInformation?->college_trip_date;
        $data['omnium'] = $personalInformation->omnium ?? false;

        return $data;
    }

    /**
     * None of the fields belong to the user row: they are its module roles and
     * its personal information.
     *
     * @param  User  $record
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $module = ModuleRepository::find(MileageServiceProvider::$module_id);

        if ($module instanceof Module) {
            ModuleHandler::syncUserRolesForModule($module, $record, $data);
        }

        PersonalInformationService::createPersonalInformation($record, $data);

        return $record;
    }

    protected function getHeaderActions(): array
    {
        return [

        ];
    }
}
