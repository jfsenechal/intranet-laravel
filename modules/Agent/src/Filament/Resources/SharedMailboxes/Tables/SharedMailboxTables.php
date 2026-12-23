<?php

declare(strict_types=1);

namespace AcMarche\Agent\Filament\Resources\SharedMailboxes\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

final class SharedMailboxTables
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('email')
            ->defaultPaginationPageOption(50)
            ->columns([
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('is_service')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Service' : 'Liste')
                    ->color(fn (bool $state): string => $state ? 'gray' : 'success'),
                TextColumn::make('description')
                    ->label('Description')
                    ->searchable()
                    ->limit(60)
                    ->placeholder('—'),
                TextColumn::make('profiles_count')
                    ->counts('profiles')
                    ->label('Profils')
                    ->badge(),
                TextColumn::make('updated_at')
                    ->label('Modifié')
                    ->since()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_service')
                    ->label('Type')
                    ->trueLabel('Services')
                    ->falseLabel('Listes'),
            ]);
    }
}
