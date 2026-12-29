<?php

declare(strict_types=1);

namespace AcMarche\EmailManagement\Filament\Pages;

use AcMarche\EmailManagement\Enums\IntegrityIssueEnum;
use AcMarche\EmailManagement\Filament\Resources\Citoyens\CitoyenResource;
use AcMarche\EmailManagement\Service\EmailIntegrityChecker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Override;

/**
 * Cross-checks the addresses of the directory and of the citoyens database, see
 * {@see EmailIntegrityChecker}. Read only: every anomaly links to the page where it is fixed.
 */
final class IntegrityCheckPage extends Page implements HasTable
{
    use InteractsWithTable;

    #[Override]
    protected string $view = 'email-management::filament.pages.integrity-check';

    #[Override]
    protected static ?string $slug = 'integrity-check';

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    #[Override]
    protected static ?int $navigationSort = 90;

    #[Override]
    protected static ?string $navigationLabel = 'Intégrité des données';

    public static function canAccess(): bool
    {
        return ListEmployePage::canAccess();
    }

    public function getTitle(): string
    {
        return 'Vérification de l\'intégrité des données';
    }

    public function getSubheading(): string
    {
        return 'Destinataires des listes absents de l\'annuaire, adresses portées par plusieurs employés, citoyens ou listes, et cohérence des comptes citoyens.';
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (?string $search, array $filters, int $page, int $recordsPerPage): LengthAwarePaginator => $this->loadRecords($search, $filters, $page, $recordsPerPage))
            ->defaultPaginationPageOption(50)
            ->searchable()
            ->emptyStateHeading('Aucune anomalie')
            ->emptyStateDescription('Les adresses de l\'annuaire et des citoyens sont cohérentes.')
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle)
            ->recordUrl(fn (array $record): ?string => $this->recordUrl($record))
            ->columns([
                TextColumn::make('type')
                    ->label('Anomalie')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => (string) IntegrityIssueEnum::from($state)->getLabel())
                    ->color(fn (string $state): string => IntegrityIssueEnum::from($state)->getColor())
                    ->tooltip(fn (array $record): string => (string) IntegrityIssueEnum::from($record['type'])->getDescription()),
                TextColumn::make('subject')
                    ->label('Concerne')
                    ->copyable()
                    ->wrap(),
                TextColumn::make('detail')
                    ->label('Détail')
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Anomalie')
                    ->options(IntegrityIssueEnum::class),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Ouvrir')
                    ->icon(Heroicon::ArrowTopRightOnSquare)
                    ->color('gray')
                    ->visible(fn (array $record): bool => $this->recordUrl($record) !== null)
                    ->url(fn (array $record): ?string => $this->recordUrl($record)),
            ]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $filters
     */
    private function loadRecords(?string $search, array $filters, int $page, int $recordsPerPage): LengthAwarePaginator
    {
        $type = IntegrityIssueEnum::tryFrom((string) ($filters['type']['value'] ?? ''));
        $typeOrder = array_flip(array_column(IntegrityIssueEnum::cases(), 'value'));

        $records = collect(app(EmailIntegrityChecker::class)->check())
            ->when($type !== null, fn (Collection $records): Collection => $records->where('type', $type->value))
            ->when(filled($search), fn (Collection $records): Collection => $records->filter(
                fn (array $record): bool => Str::contains($record['subject'].' '.$record['detail'], (string) $search, ignoreCase: true)
            ))
            ->sortBy([
                fn (array $a, array $b): int => $typeOrder[$a['type']] <=> $typeOrder[$b['type']],
                fn (array $a, array $b): int => strcmp($a['subject'], $b['subject']),
            ]);

        return new LengthAwarePaginator(
            $records->forPage($page, $recordsPerPage),
            total: $records->count(),
            perPage: $recordsPerPage,
            currentPage: $page,
        );
    }

    /**
     * @param  array{samaccountname: ?string, citoyen_id: ?int}  $record
     */
    private function recordUrl(array $record): ?string
    {
        if (filled($record['samaccountname'])) {
            return ViewEmployePage::getUrl(['samaccountname' => $record['samaccountname']]);
        }

        if (filled($record['citoyen_id'])) {
            return CitoyenResource::getUrl('view', ['record' => $record['citoyen_id']]);
        }

        return null;
    }
}
