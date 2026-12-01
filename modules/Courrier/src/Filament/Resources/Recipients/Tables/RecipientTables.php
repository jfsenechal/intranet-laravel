<?php

declare(strict_types=1);

namespace AcMarche\Courrier\Filament\Resources\Recipients\Tables;

use AcMarche\Courrier\Models\Recipient;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class RecipientTables
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('last_name')
            ->defaultPaginationPageOption(50)
            ->columns([
                TextColumn::make('last_name')
                    ->label('Nom')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('first_name')
                    ->label('Prénom')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('username')
                    ->label('Utilisateur')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable(),
                TextColumn::make('supervisor.full_name')
                    ->label('Superviseur')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => self::sortBySupervisorName($query, $direction))
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('receives_attachments')
                    ->label('PJ')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('receives_attachments')
                    ->label('Pièces jointes')
                    ->placeholder('Tous')
                    ->trueLabel('Reçoit les pièces jointes')
                    ->falseLabel('Ne reçoit pas les pièces jointes'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->recordAction(ViewAction::class)
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * full_name is an accessor, and the subquery Filament builds for a self-referencing
     * relation compares recipients to itself, so sort on an aliased subquery instead.
     */
    private static function sortBySupervisorName(Builder $query, string $direction): Builder
    {
        return $query->orderBy(
            Recipient::query()
                ->from('recipients', 'supervisors')
                ->select('supervisors.last_name')
                ->whereColumn('supervisors.id', 'recipients.supervisor_id')
                ->limit(1),
            $direction,
        );
    }
}
