<?php

declare(strict_types=1);

namespace AcMarche\Hrm\Filament\Pages;

use AcMarche\Hrm\Exceptions\GuichetCitoyenException;
use AcMarche\Hrm\Filament\Resources\Employees\EmployeeResource;
use AcMarche\Hrm\Services\GuichetCitoyenClient;
use AcMarche\Hrm\Services\SpontaneousApplicationImporter;
use AcMarche\Hrm\Services\SpontaneousApplicationRepository;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Override;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * The spontaneous applications submitted on the Guichet citoyen ("Candidature spontanée
 * Ville et CPAS").
 *
 * A Page rather than a Resource: nothing is stored locally, every row is read from the
 * Guichet citoyen API (cached for hrm.guichet_citoyen.cache_ttl seconds), so the table is fed
 * by the custom-data records() function and filtered, searched and sorted here.
 */
final class SpontaneousApplications extends Page implements HasTable
{
    use InteractsWithTable;

    /**
     * The API error of the current render, shown in the empty state so the page explains
     * itself instead of just coming up empty.
     */
    public ?string $apiError = null;

    #[Override]
    protected static string|null|BackedEnum $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    #[Override]
    protected static ?string $navigationLabel = 'Candidatures spontanées';

    #[Override]
    protected static string|null|UnitEnum $navigationGroup = 'Personnel';

    #[Override]
    protected static ?int $navigationSort = 20;

    #[Override]
    protected static ?string $slug = 'spontaneous-applications';

    #[Override]
    protected string $view = 'hrm::filament.pages.spontaneous-applications';

    /**
     * The rows expose candidates' contact details and letters, so the page stays with the
     * HR administrators. The API access itself sees every application, so this check is the
     * only thing standing between a user and the data.
     */
    public static function canAccess(array $parameters = []): bool
    {
        return Gate::forUser(auth()->user())->check('hrm-administrator');
    }

    public function getTitle(): string
    {
        return 'Candidatures spontanées';
    }

    public function getSubheading(): ?string
    {
        return 'Candidatures déposées sur le Guichet citoyen via le formulaire « Candidature spontanée Ville et CPAS ».';
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (?string $search, ?string $sortColumn, ?string $sortDirection, array $filters): array => $this->loadRecords($search, $sortColumn, $sortDirection, $filters))
            ->columns([
                TextColumn::make('received_at')
                    ->label('Déposée le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('last_name')
                    ->label('Nom')
                    ->weight(FontWeight::Medium)
                    ->state(fn (array $record): string => mb_trim(Str::upper($record['last_name']).' '.$record['first_name']))
                    ->description(fn (array $record): ?string => $record['email'])
                    ->sortable(),
                TextColumn::make('phone')
                    ->label('Téléphone')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('postal_code')
                    ->label('Code postal')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('city')
                    ->label('Ville')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('institution')
                    ->label('Institution')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('fields_of_work')
                    ->label('Domaines')
                    ->badge()
                    ->tooltip(fn (array $record): string => implode(', ', $record['functions']))
                    ->placeholder('—'),
                TextColumn::make('diplomas')
                    ->label('Diplôme')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->color(fn (array $record): string => $record['is_closed'] ? 'gray' : 'warning')
                    ->placeholder('—')
                    ->sortable(),
                IconColumn::make('has_motivation_letter')
                    ->label('Lettre')
                    ->state(fn (array $record): bool => $record['motivation_letter'] !== null)
                    ->boolean(),
                IconColumn::make('is_imported')
                    ->label('Importée')
                    ->boolean()
                    ->trueIcon(Heroicon::OutlinedCheckCircle)
                    ->falseIcon(Heroicon::OutlinedMinus)
                    ->falseColor('gray'),
            ])
            ->filtersFormColumns(2)
            ->persistFiltersInSession()
            ->filters([
                SelectFilter::make('institution')
                    ->label('Institution')
                    ->options(fn (): array => $this->distinctOptions('institution')),
                SelectFilter::make('field_of_work')
                    ->label('Domaine')
                    ->options(array_combine(
                        SpontaneousApplicationRepository::FIELDS_OF_WORK,
                        SpontaneousApplicationRepository::FIELDS_OF_WORK,
                    )),
                SelectFilter::make('status')
                    ->label('Statut')
                    ->options(fn (): array => $this->distinctOptions('status')),
                Filter::make('city')
                    ->schema([
                        TextInput::make('city')
                            ->label('Ville ou code postal'),
                    ])
                    ->indicateUsing(fn (array $data): ?string => filled($data['city'] ?? null)
                        ? 'Ville ou code postal : '.mb_trim($data['city'])
                        : null),
                TernaryFilter::make('is_closed')
                    ->label('Traitement')
                    ->trueLabel('Terminées')
                    ->falseLabel('En cours'),
                TernaryFilter::make('is_imported')
                    ->label('Import')
                    ->trueLabel('Importées')
                    ->falseLabel('Pas encore importées'),
            ])
            ->defaultSort('received_at', 'desc')
            ->searchable()
            ->searchPlaceholder('Nom, email, fonction')
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading(fn (): string => $this->apiError ?? 'Aucune candidature')
            ->emptyStateDescription(fn (): ?string => $this->apiError !== null
                ? "Les candidatures n'ont pas pu être lues sur le Guichet citoyen."
                : null)
            ->emptyStateIcon(Heroicon::OutlinedInbox)
            ->resolveSelectedRecordsUsing(fn (array $keys, bool $isTrackingDeselectedKeys, array $deselectedKeys): Collection => $this->resolveSelectedRecords($keys, $isTrackingDeselectedKeys, $deselectedKeys))
            ->toolbarActions([
                BulkAction::make('import_selected')
                    ->label('Importer la sélection')
                    ->icon(Heroicon::OutlinedArrowDownOnSquareStack)
                    ->requiresConfirmation()
                    ->modalHeading('Importer les candidatures sélectionnées')
                    ->modalDescription('Chaque candidat est ajouté au personnel avec le statut « Candidature », ou rattaché à la fiche qui porte déjà son email. Les candidatures déjà importées, ou pas encore au statut « '.SpontaneousApplicationImporter::IMPORTABLE_STATUS.' », sont ignorées.')
                    ->authorize(fn (): bool => self::canAccess())
                    ->action(fn (Collection $records) => $this->importApplications($records))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->recordAction('details')
            ->recordActions([
                Action::make('details')
                    ->label('Détails')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->modalHeading(fn (array $record): string => mb_trim($record['first_name'].' '.$record['last_name']).' · n°'.$record['number'])
                    ->modalWidth(Width::TwoExtraLarge)
                    ->modalContent(fn (array $record) => view('hrm::filament.spontaneous-applications.details', ['application' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fermer'),
                Action::make('import')
                    ->label('Importer')
                    ->icon(Heroicon::OutlinedArrowDownOnSquare)
                    ->color('primary')
                    ->visible(fn (array $record): bool => ! $record['is_imported'])
                    ->disabled(fn (array $record): bool => ! SpontaneousApplicationImporter::hasImportableStatus($record))
                    ->tooltip(fn (array $record): ?string => SpontaneousApplicationImporter::hasImportableStatus($record)
                        ? null
                        : 'Importable une fois au statut « '.SpontaneousApplicationImporter::IMPORTABLE_STATUS.' »')
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record): string => 'Importer la candidature de '.mb_trim($record['first_name'].' '.$record['last_name']))
                    ->modalDescription('Le candidat est ajouté au personnel avec le statut « Candidature », ou rattaché à la fiche qui porte déjà son email. Une candidature est créée par fonction souhaitée, avec la lettre de motivation.')
                    ->authorize(fn (): bool => self::canAccess())
                    ->action(fn (array $record) => $this->importApplications(collect([$record['id'] => $record]))),
                ActionGroup::make([
                    $this->downloadAction('motivation_letter', 'Lettre de motivation'),
                    $this->downloadAction('summary', 'Récapitulatif'),
                    Action::make('backoffice')
                        ->label('Ouvrir sur le Guichet')
                        ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                        ->url(fn (array $record): ?string => $record['backoffice_url'], shouldOpenInNewTab: true)
                        ->visible(fn (array $record): bool => filled($record['backoffice_url'])),
                ]),
            ]);
    }

    /**
     * @return array<int, Action>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label('Rafraîchir')
                ->icon(Heroicon::ArrowPath)
                ->color('gray')
                ->action(function (): void {
                    app(SpontaneousApplicationRepository::class)->refresh();
                    $this->resetTable();

                    Notification::make()
                        ->title('Candidatures rechargées depuis le Guichet citoyen')
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * @param  Collection<int|string, array<string, mixed>>  $records
     * @param  array<string, array<string, mixed>>  $filters
     * @return Collection<int|string, array<string, mixed>>
     */
    private static function applyFilters(Collection $records, array $filters): Collection
    {
        $institution = $filters['institution']['value'] ?? null;
        $fieldOfWork = $filters['field_of_work']['value'] ?? null;
        $status = $filters['status']['value'] ?? null;
        $isClosed = $filters['is_closed']['value'] ?? null;
        $isImported = $filters['is_imported']['value'] ?? null;
        $city = filled($filters['city']['city'] ?? null) ? Str::lower(Str::ascii(mb_trim($filters['city']['city']))) : null;

        return $records
            ->when(filled($institution), fn (Collection $rows): Collection => $rows->where('institution', $institution))
            ->when(filled($fieldOfWork), fn (Collection $rows): Collection => $rows->filter(
                fn (array $row): bool => in_array($fieldOfWork, $row['fields_of_work'], true),
            ))
            ->when(filled($city), fn (Collection $rows): Collection => $rows->filter(
                fn (array $row): bool => str_contains(Str::lower(Str::ascii($row['city'])), $city)
                    || str_starts_with($row['postal_code'], $city),
            ))
            ->when(filled($status), fn (Collection $rows): Collection => $rows->where('status', $status))
            ->when(filled($isClosed), fn (Collection $rows): Collection => $rows->where('is_closed', (bool) $isClosed))
            ->when(filled($isImported), fn (Collection $rows): Collection => $rows->where('is_imported', (bool) $isImported));
    }

    /**
     * @param  Collection<int|string, array<string, mixed>>  $records
     * @return Collection<int|string, array<string, mixed>>
     */
    private static function filterBySearch(Collection $records, ?string $search): Collection
    {
        if (blank($search)) {
            return $records;
        }

        $needle = Str::lower(Str::ascii($search));

        return $records->filter(fn (array $record): bool => str_contains(
            Str::lower(Str::ascii(implode(' ', [
                $record['last_name'],
                $record['first_name'],
                $record['email'],
                $record['number'],
                implode(' ', $record['functions']),
            ]))),
            $needle,
        ));
    }

    /**
     * Filament does not hand the table's defaultSort() to a records() callback: with no
     * sort column chosen, fall back to the most recent applications first.
     *
     * @param  Collection<int|string, array<string, mixed>>  $records
     * @return Collection<int|string, array<string, mixed>>
     */
    private static function sort(Collection $records, ?string $sortColumn, ?string $sortDirection): Collection
    {
        $descending = $sortColumn === null || $sortDirection === 'desc';

        return match ($sortColumn) {
            'last_name' => $records->sortBy(
                fn (array $record): string => Str::lower(Str::ascii($record['last_name'].' '.$record['first_name'])),
                descending: $descending,
            ),
            'institution', 'status' => $records->sortBy(fn (array $record): string => (string) $record[$sortColumn], descending: $descending),
            default => $records->sortBy(fn (array $record): int => $record['received_at']?->getTimestamp() ?? 0, descending: $descending),
        };
    }

    /**
     * Import the given rows, then tell how many were imported, skipped or failed. A single
     * import opens the candidate's record.
     *
     * @param  Collection<int|string, array<string, mixed>>  $records
     */
    private function importApplications(Collection $records): void
    {
        $importer = app(SpontaneousApplicationImporter::class);
        $imported = [];
        $skipped = 0;
        $notAnswered = 0;
        $errors = [];

        foreach ($records as $record) {
            if (! SpontaneousApplicationImporter::hasImportableStatus($record)) {
                $notAnswered++;

                continue;
            }

            try {
                $employee = $importer->import($record);
            } catch (GuichetCitoyenException $guichetCitoyenException) {
                $errors[] = "n°{$record['number']} : {$guichetCitoyenException->getMessage()}";

                continue;
            }

            if ($employee === null) {
                $skipped++;

                continue;
            }

            $imported[] = $employee;
        }

        $this->resetTable();

        $body = collect([
            $skipped > 0 ? "{$skipped} déjà importée(s), ignorée(s)." : null,
            $notAnswered > 0 ? "{$notAnswered} pas encore au statut « ".SpontaneousApplicationImporter::IMPORTABLE_STATUS.' », ignorée(s).' : null,
            $errors !== [] ? 'Échec : '.implode(' ; ', $errors) : null,
        ])->filter()->implode(' ');

        $notification = Notification::make()
            ->title(count($imported).' candidature(s) importée(s)')
            ->body($body !== '' ? $body : null);

        ($errors === [] ? $notification->success() : $notification->warning())->send();

        if (count($imported) === 1) {
            $this->redirect(EmployeeResource::getUrl('view', ['record' => $imported[0]]));
        }
    }

    /**
     * The selected rows, looked up in the whole list so a selection spanning several pages
     * (or "select all") is imported entirely.
     *
     * @param  array<int, int|string>  $keys
     * @param  array<int, int|string>  $deselectedKeys
     * @return Collection<int|string, array<string, mixed>>
     */
    private function resolveSelectedRecords(array $keys, bool $isTrackingDeselectedKeys, array $deselectedKeys): Collection
    {
        try {
            $records = app(SpontaneousApplicationRepository::class)->all();
        } catch (GuichetCitoyenException) {
            return collect();
        }

        return collect($isTrackingDeselectedKeys ? Arr::except($records, $deselectedKeys) : Arr::only($records, $keys));
    }

    /**
     * Stream a file attached to the application through the API, since its download URL
     * redirects to the Guichet citoyen login page without the API credentials.
     */
    private function downloadAction(string $key, string $label): Action
    {
        return Action::make('download_'.$key)
            ->label($label)
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->visible(fn (array $record): bool => $record[$key] !== null)
            ->authorize(fn (): bool => self::canAccess())
            ->action(function (array $record) use ($key): ?StreamedResponse {
                $file = $record[$key];

                try {
                    $content = app(GuichetCitoyenClient::class)->downloadFile($file['url']);
                } catch (GuichetCitoyenException $guichetCitoyenException) {
                    Notification::make()
                        ->title('Téléchargement impossible')
                        ->body($guichetCitoyenException->getMessage())
                        ->danger()
                        ->send();

                    return null;
                }

                return response()->streamDownload(function () use ($content): void {
                    echo $content;
                }, $file['filename']);
            });
    }

    /**
     * One row per application, keyed by submission id so Filament tracks the rows across
     * Livewire updates and sends a record action to the application it was clicked on.
     *
     * @param  array<string, array<string, mixed>>  $filters
     * @return array<int|string, array<string, mixed>>
     */
    private function loadRecords(?string $search, ?string $sortColumn, ?string $sortDirection, array $filters): array
    {
        $this->apiError = null;

        try {
            $records = collect(app(SpontaneousApplicationRepository::class)->all());
        } catch (GuichetCitoyenException $guichetCitoyenException) {
            $this->apiError = $guichetCitoyenException->getMessage();

            Notification::make()
                ->title('Erreur de lecture du Guichet citoyen')
                ->body($guichetCitoyenException->getMessage())
                ->danger()
                ->send();

            return [];
        }

        $importedReferences = app(SpontaneousApplicationImporter::class)->importedReferences($records);
        $records = $records->map(fn (array $record): array => [
            ...$record,
            'is_imported' => isset($importedReferences[SpontaneousApplicationImporter::reference($record)]),
        ]);

        $records = self::applyFilters($records, $filters);
        $records = self::filterBySearch($records, $search);

        return self::sort($records, $sortColumn, $sortDirection)->all();
    }

    /**
     * The values of a column present in the applications, for a select filter.
     *
     * @return array<string, string>
     */
    private function distinctOptions(string $key): array
    {
        try {
            $values = collect(app(SpontaneousApplicationRepository::class)->all())
                ->pluck($key)
                ->filter()
                ->unique()
                ->sort()
                ->values()
                ->all();
        } catch (GuichetCitoyenException) {
            return [];
        }

        return array_combine($values, $values);
    }
}
