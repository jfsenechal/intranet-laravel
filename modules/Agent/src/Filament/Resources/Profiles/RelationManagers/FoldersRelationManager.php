<?php

declare(strict_types=1);

namespace AcMarche\Agent\Filament\Resources\Profiles\RelationManagers;

use AcMarche\Agent\Models\Folder;
use Filament\Actions\AttachAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Override;

final class FoldersRelationManager extends RelationManager
{
    #[Override]
    protected static string $relationship = 'folders';

    #[Override]
    protected static ?string $title = 'Dossiers partagés';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('recordId')
                ->label('Dossier')
                ->relationship(titleAttribute: 'name')
                ->searchable()
                ->preload()
                ->required(),
        ]);
    }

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
            ])
            ->headerActions([
                AttachAction::make()
                    ->recordSelectSearchColumns(['description', 'name'])
                    ->recordSelectOptionsQuery(fn ($query) => $query->orderBy('description'))
                    ->preloadRecordSelect()
                    ->multiple(),
            ])
            ->recordActions([
                DetachAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DetachBulkAction::make(),
                ]),
            ]);
    }
}
