<?php

declare(strict_types=1);

namespace AcMarche\Agent\Filament\Resources\Profiles\RelationManagers;

use AcMarche\Agent\Ldap\ProfileLinkSynchronizer;
use AcMarche\Agent\Models\Folder;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Override;

/**
 * Read-only: the Active Directory groups of the account, see agent:sync-folders, and the
 * folders suggested in the profile form, flagged until the account joins the group. A folder
 * reached through nested groups shows the groups of the account it comes from.
 */
final class FoldersRelationManager extends RelationManager
{
    #[Override]
    protected static string $relationship = 'folders';

    #[Override]
    protected static ?string $title = 'Dossiers partagés';

    /**
     * Labels of the folders shown in the "Hérité de" column, by id, read once per request.
     *
     * @var array<int, string>|null
     */
    private ?array $viaLabels = null;

    public function table(Table $table): Table
    {
        return $table
            ->recordTitle(fn (Folder $record): string => $record->label())
            ->defaultSort('description')
            ->defaultPaginationPageOption(50)
            ->columns([
                TextColumn::make('description')
                    ->label('Chemin')
                    ->getStateUsing(fn (Folder $record): string => $record->label())
                    ->searchable(['description', 'name'])
                    ->sortable(),
                TextColumn::make('suggestion')
                    ->label('Statut')
                    ->badge()
                    ->getStateUsing(fn (Folder $record): string => $record->pivot->suggestion ? 'Suggéré' : 'Active Directory')
                    ->color(fn (string $state): string => $state === 'Suggéré' ? 'warning' : 'success')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('profile_folder.suggestion', $direction)),
                TextColumn::make('via')
                    ->label('Hérité de')
                    ->badge()
                    ->color('gray')
                    ->getStateUsing(fn (Folder $record): array => $this->viaLabelsOf($record))
                    ->placeholder('—'),
                TextColumn::make('parent.name')
                    ->label('Parent')
                    ->placeholder('—')
                    ->toggleable(),
            ]);
    }

    /**
     * @return list<string> the labels of the folders of the account the record is reached through
     */
    private function viaLabelsOf(Folder $record): array
    {
        $ids = ProfileLinkSynchronizer::decodeVia($record->pivot->via);
        if ($ids === []) {
            return [];
        }

        $this->viaLabels ??= $this->getOwnerRecord()->folders()
            ->get(['folders.id', 'folders.name', 'folders.description'])
            ->mapWithKeys(fn (Folder $folder): array => [$folder->id => $folder->label()])
            ->all();

        return array_values(array_filter(array_map(
            fn (int $id): ?string => $this->viaLabels[$id] ?? null,
            $ids,
        )));
    }
}
