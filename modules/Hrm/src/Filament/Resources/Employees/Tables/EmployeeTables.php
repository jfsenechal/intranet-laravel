<?php

declare(strict_types=1);

namespace AcMarche\Hrm\Filament\Resources\Employees\Tables;

use AcMarche\Hrm\Enums\StatusEnum;
use AcMarche\Hrm\Filament\Filters\DirectionFilter;
use AcMarche\Hrm\Filament\Filters\EmployerFilter;
use AcMarche\Hrm\Filament\Filters\PayScaleFilter;
use AcMarche\Hrm\Filament\Filters\ServiceFilter;
use AcMarche\Hrm\Models\Employee;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class EmployeeTables
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('last_name')
            ->defaultPaginationPageOption(50)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'activeContracts.employer',
                'activeContracts.direction',
                'applications.jobFunction',
            ]))
            ->columns([
                TextColumn::make('last_name')
                    ->label('Nom')
                    ->searchable()
                    ->sortable()
                    ->limit(70),
                TextColumn::make('first_name')
                    ->label('Prénom')
                    ->searchable()
                    ->sortable()
                    ->limit(70),
                TextColumn::make('active_functions')
                    ->label('Fonctions')
                    ->state(fn (Employee $record): string => $record->displayedFunctions())
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('active_employers')
                    ->label('Employeurs')
                    ->state(fn (Employee $record): string => $record->activeContracts
                        ->pluck('employer.name')
                        ->filter()
                        ->unique()
                        ->implode(', '))
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('active_directions')
                    ->label('Directions')
                    ->state(fn (Employee $record): string => $record->activeContracts
                        ->pluck('direction.name')
                        ->filter()
                        ->unique()
                        ->implode(', '))
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('postal_code')
                    ->label('Code postal')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('city')
                    ->label('Ville')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('hired_at')
                    ->label('Entré')
                    ->date('d/m/Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('private_email')
                    ->label('Email')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_archived')
                    ->label('Archivé')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filtersFormColumns(2)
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
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, $serviceId): Builder => $query->whereHas(
                            'contracts',
                            fn (Builder $query) => $query->where('service_id', $serviceId)->active(),
                        ),
                    )),
                DirectionFilter::make()
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, $directionId): Builder => $query->whereHas(
                            'contracts',
                            fn (Builder $query) => $query->where('direction_id', $directionId)->active(),
                        ),
                    )),
                Filter::make('city')
                    ->schema([
                        TextInput::make('city')
                            ->label('Ville ou code postal'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['city'] ?? null) ? mb_trim($data['city']) : null,
                        fn (Builder $query, string $search): Builder => $query->where(
                            fn (Builder $query): Builder => $query
                                ->where('city', 'like', '%'.$search.'%')
                                ->orWhere('postal_code', 'like', $search.'%')
                        ),
                    ))
                    ->indicateUsing(fn (array $data): ?string => filled($data['city'] ?? null)
                        ? 'Ville ou code postal : '.mb_trim($data['city'])
                        : null),
                TernaryFilter::make('is_archived')
                    ->label('Archive')
                    ->placeholder('Tous')
                    ->trueLabel('Archives')
                    ->falseLabel('Non archives'),
                TernaryFilter::make('has_active_contract')
                    ->label('Contrat actif')
                    ->placeholder('Tous')
                    ->trueLabel('Avec contrat actif')
                    ->falseLabel('Sans contrat actif')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereHas(
                            'contracts',
                            fn (Builder $query) => $query->active()
                        ),
                        false: fn (Builder $query): Builder => $query->whereDoesntHave(
                            'contracts',
                            fn (Builder $query) => $query->active()
                        ),
                    ),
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

    public static function relation(Table $table): Table
    {
        return $table
            ->defaultSort('last_name')
            ->defaultPaginationPageOption(25)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'activeContracts.direction',
                'applications.jobFunction',
            ]))
            ->columns([
                TextColumn::make('last_name')
                    ->label('Nom')
                    ->searchable()
                    ->sortable()
                    ->limit(70),
                TextColumn::make('first_name')
                    ->label('Prénom')
                    ->searchable()
                    ->sortable()
                    ->limit(70),
                TextColumn::make('active_functions')
                    ->label('Fonctions')
                    ->state(fn (Employee $record): string => $record->displayedFunctions())
                    ->wrap(),
                TextColumn::make('active_directions')
                    ->label('Directions')
                    ->state(fn (Employee $record): string => $record->activeContracts
                        ->pluck('direction.name')
                        ->filter()
                        ->unique()
                        ->implode(', '))
                    ->wrap()
                    ->toggleable(),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->recordAction(ViewAction::class);
    }
}
