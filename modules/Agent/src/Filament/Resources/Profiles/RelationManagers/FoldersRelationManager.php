<?php

declare(strict_types=1);

namespace AcMarche\Agent\Filament\Resources\Profiles\RelationManagers;

use AcMarche\Agent\Models\Folder;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Override;

/**
 * Read-only: the folders of a profile are the Active Directory groups of its account,
 * see agent:sync-folders.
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
            ->columns([
                TextColumn::make('description')
                    ->label('Chemin')
                    ->getStateUsing(fn (Folder $record): string => $record->label())
                    ->searchable(['description', 'name'])
                    ->sortable(),
                TextColumn::make('parent.name')
                    ->label('Parent')
                    ->placeholder('—')
                    ->toggleable(),
            ]);
    }
}
