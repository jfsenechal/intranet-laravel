<?php

declare(strict_types=1);

namespace AcMarche\Agent\Filament\Resources\Profiles\RelationManagers;

use AcMarche\Agent\Models\Folder;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Override;

/**
 * Read-only: the Active Directory groups of the account, see agent:sync-folders, and the
 * folders suggested in the profile form, flagged until the account joins the group.
 */
final class FoldersRelationManager extends RelationManager
{
    #[Override]
    protected static string $relationship = 'folders';

    #[Override]
    protected static ?string $title = 'Dossiers partagés';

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
                TextColumn::make('parent.name')
                    ->label('Parent')
                    ->placeholder('—')
                    ->toggleable(),
            ]);
    }
}
