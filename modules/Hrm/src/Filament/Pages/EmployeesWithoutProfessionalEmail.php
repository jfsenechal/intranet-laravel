<?php

declare(strict_types=1);

namespace AcMarche\Hrm\Filament\Pages;

use AcMarche\Hrm\Enums\StatusEnum;
use AcMarche\Hrm\Filament\Filters\DirectionFilter;
use AcMarche\Hrm\Filament\Filters\EmployerFilter;
use AcMarche\Hrm\Filament\Filters\PayScaleFilter;
use AcMarche\Hrm\Filament\Filters\ServiceFilter;
use AcMarche\Hrm\Filament\Pages\Schemas\EmployeeMessageForm;
use AcMarche\Hrm\Mail\EmployeeMessageMail;
use AcMarche\Hrm\Models\Employee;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Override;
use UnitEnum;

/**
 * The agents under an active contract who have no professional email encoded,
 * but can be reached on a private address — so HR knows whose record to complete.
 */
final class EmployeesWithoutProfessionalEmail extends Page implements HasTable
{
    use InteractsWithTable;

    #[Override]
    protected static string|null|BackedEnum $navigationIcon = Heroicon::OutlinedEnvelopeOpen;

    #[Override]
    protected static ?string $navigationLabel = 'Agents sans email pro';

    #[Override]
    protected static string|null|UnitEnum $navigationGroup = 'Listing';

    #[Override]
    protected static ?int $navigationSort = 10;

    #[Override]
    protected string $view = 'hrm::filament.pages.employees-without-professional-email';

    /**
     * The rows expose private addresses, so the page stays with the HR administrators.
     */
    public static function canAccess(array $parameters = []): bool
    {
        return Gate::forUser(auth()->user())->check('hrm-administrator');
    }

    public function getTitle(): string
    {
        return 'Agents sans email professionnel';
    }

    public function getSubheading(): ?string
    {
        return 'Agents sous contrat actif dont aucun email professionnel n\'est encodé, '
            .'mais qui disposent d\'une adresse privée.'.
            "Cette liste servira à l'envoi des actualités";
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn(): Builder => Employee::query()
                ->where('status', StatusEnum::AGENT->value)
                ->whereHas('activeContracts')
                ->where(function (Builder $query): void {
                    $query->whereNull('professional_email')
                        ->orWhere('professional_email', '');
                })
                ->whereNotNull('private_email')
                ->where('private_email', '!=', ''))
            ->defaultSort('last_name')
            ->defaultPaginationPageOption(50)
            ->emptyStateHeading('Aucun agent sans email professionnel')
            ->columns([
                TextColumn::make('last_name')
                    ->label('Nom')
                    ->weight(FontWeight::Medium)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('first_name')
                    ->label('Prénom')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('private_email')
                    ->label('Email privé')
                    ->copyable()
                    ->searchable()
                    ->sortable(),
            ])
            ->filtersLayout(FiltersLayout::Modal)
            ->filtersFormColumns(3)
            ->persistFiltersInSession()
            ->filters([
                SelectFilter::make('status')
                    ->label('Statut')
                    ->options(StatusEnum::class)
                    ->default(StatusEnum::AGENT->value),
                EmployerFilter::makeThrough('contracts', activeOnly: true),
                PayScaleFilter::make(),
                ServiceFilter::make()
                    ->query(fn(Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn(Builder $query, $serviceId): Builder => $query->whereHas(
                            'contracts',
                            fn(Builder $query) => $query->where('service_id', $serviceId)->active(),
                        ),
                    )),
                DirectionFilter::make()
                    ->query(fn(Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn(Builder $query, $directionId): Builder => $query->whereHas(
                            'contracts',
                            fn(Builder $query) => $query->where('direction_id', $directionId)->active(),
                        ),
                    )),
            ]);
    }

    /**
     * @return array<int, Action>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendMessage')
                ->label('Envoyer un message')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->modalHeading('Envoyer un message aux agents listés')
                ->modalDescription(
                    'Chaque agent de la liste filtrée reçoit le message sur son adresse privée, '
                    .'envoyé depuis votre adresse email.'
                )
                ->modalSubmitActionLabel('Envoyer')
                ->schema(fn(Schema $schema): Schema => EmployeeMessageForm::configure($schema))
                ->action(function (array $data): void {
                    $recipients = $this->recipientEmails();

                    foreach ($recipients as $email) {
                        Mail::to($email)->send(
                            new EmployeeMessageMail(
                                messageSubject: $data['subject'],
                                content: $data['content'],
                                attachmentPaths: array_values($data['attachments'] ?? []),
                            )
                        );
                    }

                    Notification::make()
                        ->title(count($recipients).' message(s) envoyé(s)')
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * The private addresses of the agents the table currently shows, filters and search included.
     * One mail per agent, so no one sees the others' private address.
     *
     * @return array<int, string>
     */
    private function recipientEmails(): array
    {
        return $this->getFilteredTableQuery()
            ->pluck('private_email')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
