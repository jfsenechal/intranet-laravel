<?php

declare(strict_types=1);

namespace AcMarche\Hrm\Filament\Resources\Employees\Pages;

use AcMarche\Hrm\Filament\Actions\ExportPdfAction;
use AcMarche\Hrm\Filament\Resources\Absences\AbsenceResource;
use AcMarche\Hrm\Filament\Resources\Applications\Schemas\ApplicationForm;
use AcMarche\Hrm\Filament\Resources\Contracts\ContractResource;
use AcMarche\Hrm\Filament\Resources\Deadlines\DeadlineResource;
use AcMarche\Hrm\Filament\Resources\Diplomas\Schemas\DiplomaForm;
use AcMarche\Hrm\Filament\Resources\Employees\EmployeeResource;
use AcMarche\Hrm\Filament\Resources\Evaluations\Schemas\EvaluationForm;
use AcMarche\Hrm\Filament\Resources\HrDocuments\HrDocumentCreator;
use AcMarche\Hrm\Filament\Resources\HrDocuments\Schemas\HrDocumentForm;
use AcMarche\Hrm\Filament\Resources\Internships\Schemas\InternshipForm;
use AcMarche\Hrm\Filament\Resources\SmsReminders\SmsReminderResource;
use AcMarche\Hrm\Filament\Resources\Trainings\TrainingResource;
use AcMarche\Hrm\Filament\Resources\Valorizations\Schemas\ValorizationForm;
use AcMarche\Hrm\Models\Application;
use AcMarche\Hrm\Models\Diploma;
use AcMarche\Hrm\Models\Employee;
use AcMarche\Hrm\Models\Evaluation;
use AcMarche\Hrm\Models\Internship;
use AcMarche\Hrm\Models\Valorization;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use Override;

final class ViewEmployee extends ViewRecord
{
    #[Override]
    protected static string $resource = EmployeeResource::class;

    public function getTitle(): string|Htmlable
    {
        return $this->record->last_name.' '.$this->record->first_name;
    }

    protected function getHeaderActions(): array
    {
        if (! Gate::forUser(auth()->user())->check('hrm-administrator')) {
            return [];
        }

        /** @var Employee $employee */
        $employee = $this->record;
        $employeeId = ['employee_id' => $employee->id];

        return [
            EditAction::make()
                ->icon(Heroicon::Pencil),
            ExportPdfAction::make(),
            ActionGroup::make([
                ActionGroup::make([
                    Action::make('addAbsence')
                        ->label('Ajouter une absence')
                        ->icon('tabler-plus')
                        ->url(AbsenceResource::getUrl('create', $employeeId)),
                    Action::make('addDeadline')
                        ->label('Ajouter une échéance')
                        ->icon('tabler-plus')
                        ->url(DeadlineResource::getUrl('create', $employeeId)),
                    Action::make('addContract')
                        ->label('Ajouter un contrat')
                        ->icon('tabler-plus')
                        ->url(ContractResource::getUrl('create', $employeeId)),
                    Action::make('addTraining')
                        ->label('Ajouter une formation')
                        ->icon('tabler-plus')
                        ->url(TrainingResource::getUrl('create', $employeeId)),
                    Action::make('addSms')
                        ->label('Ajouter un rappel SMS')
                        ->icon('tabler-plus')
                        ->url(SmsReminderResource::getUrl('create', $employeeId)),
                    Action::make('addDocument')
                        ->label('Ajouter un document')
                        ->icon('tabler-plus')
                        ->modal()
                        ->modalHeading('Ajouter un document')
                        ->schema(HrDocumentForm::getSchema())
                        ->action(function (array $data, Employee $record): void {
                            HrDocumentCreator::createForEmployee($record, $data);
                        })
                        ->successNotificationTitle('Document ajouté'),
                    CreateAction::make('addDiploma')
                        ->label('Ajouter un diplôme')
                        ->icon('tabler-plus')
                        ->modal()
                        ->model(Diploma::class)
                        ->modalHeading('Ajouter un diplôme')
                        ->schema(fn (Schema $schema) => DiplomaForm::configure($schema))
                        ->action(function (array $data) use ($employee): void {
                            $employee->diplomas()->create($data);
                        }),
                    CreateAction::make('addEvaluation')
                        ->label('Ajouter une évaluation')
                        ->icon('tabler-plus')->modal()
                        ->model(Evaluation::class)
                        ->modalHeading('Ajouter une évaluation')
                        ->schema(fn (Schema $schema) => EvaluationForm::configure($schema))
                        ->action(function (array $data) use ($employee): void {
                            $employee->evaluations()->create($data);
                        }),

                ])->dropdown(false),
                CreateAction::make('addValorization')
                    ->label('Ajouter une valorisation')
                    ->icon('tabler-plus')
                    ->modal()
                    ->model(Valorization::class)
                    ->schema(fn (Schema $schema) => ValorizationForm::configure($schema))
                    ->modalHeading(function () use ($employee): string {
                        return 'Ajouter une valorisation pour '.$employee->last_name.' '.$employee->first_name;
                    })
                    ->action(function (array $data) use ($employee): void {
                        $employee->valorizations()->create($data);
                    }),
                CreateAction::make('addInternship')
                    ->label('Ajouter un stage')
                    ->icon('tabler-plus')
                    ->modal()
                    ->model(Internship::class)
                    ->schema(fn (Schema $schema) => InternshipForm::configure($schema))
                    ->modalHeading(function () use ($employee): string {
                        return 'Ajouter un stage pour '.$employee->last_name.' '.$employee->first_name;
                    })
                    ->action(function (array $data) use ($employee): void {
                        $employee->internships()->create($data);
                    }),
                CreateAction::make('addApplication')
                    ->label('Ajouter une candidature')
                    ->icon('tabler-plus')
                    ->modal()
                    ->model(Application::class)
                    ->schema(fn (Schema $schema) => ApplicationForm::configure($schema))
                    ->mountUsing(function (Schema $schema) use ($employee): void {
                        $schema->fill(['employee_id' => $employee->id]);
                    })
                    ->modalHeading(function () use ($employee): string {
                        return 'Ajouter une candidature pour '.$employee->last_name.' '.$employee->first_name;
                    })
                    ->action(function (array $data) use ($employee): void {
                        $employee->applications()->create($data);
                    }),
            ])
                ->label('Ajouter...')
                ->color('success')
                ->icon('tabler-plus')
                ->dropdownWidth(Width::FitContent)
                ->button(),
            DeleteAction::make()
                ->icon(Heroicon::Trash),
        ];
    }
}
