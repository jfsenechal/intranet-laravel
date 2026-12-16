<?php

declare(strict_types=1);

namespace AcMarche\Mileage\Filament\Resources\Users\Schemas;

use AcMarche\Mileage\Models\PersonalInformation;
use AcMarche\Mileage\Providers\MileageServiceProvider;
use App\Models\User;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        /** @var User|null $user */
        $user = $schema->getRecord();
        $personalInformation = $user instanceof User
            ? PersonalInformation::where('username', $user->username)->first()
            : null;

        return $schema
            ->components([
                Section::make('Frais de déplacement')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('username')
                            ->label('Nom d\'utilisateur'),
                        TextEntry::make('email')
                            ->label('Email'),
                        TextEntry::make('college_trip_date')
                            ->label('Date de la décision du Collège')
                            ->state($personalInformation?->college_trip_date)
                            ->date('d/m/Y')
                            ->placeholder('Non renseignée'),
                        IconEntry::make('omnium')
                            ->label('Retenue omnium')
                            ->state($personalInformation->omnium ?? false)
                            ->boolean(),
                        TextEntry::make('mileage_roles')
                            ->label('Rôles')
                            ->state(fn (User $record): array => $record
                                ->rolesByModule(MileageServiceProvider::$module_id)
                                ->pluck('name')
                                ->all())
                            ->badge()
                            ->placeholder('Aucun rôle')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
