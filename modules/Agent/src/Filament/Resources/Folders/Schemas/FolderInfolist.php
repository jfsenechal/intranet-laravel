<?php

declare(strict_types=1);

namespace AcMarche\Agent\Filament\Resources\Folders\Schemas;

use AcMarche\Agent\Filament\Resources\Profiles\ProfileResource;
use AcMarche\Agent\Models\Folder;
use AcMarche\Agent\Models\Profile;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class FolderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Dossier')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')
                            ->label('Nom')
                            ->copyable(),
                        TextEntry::make('description')
                            ->label('Chemin')
                            ->placeholder('—')
                            ->copyable(),
                        TextEntry::make('parent.name')
                            ->label('Parent')
                            ->placeholder('—'),
                    ]),
                Section::make('Membres')
                    ->description(fn (Folder $record): string => self::membersCount($record))
                    ->schema([
                        RepeatableEntry::make('profiles')
                            ->hiddenLabel()
                            ->placeholder('Aucun profil n\'a accès à ce dossier.')
                            ->state(fn (Folder $record) => $record->profiles()
                                ->orderBy('last_name')
                                ->orderBy('first_name')
                                ->get())
                            ->columns(2)
                            ->schema([
                                TextEntry::make('full_name')
                                    ->label('Nom')
                                    ->state(fn (Profile $record): string => $record->fullName())
                                    ->url(fn (Profile $record): string => ProfileResource::getUrl('view', ['record' => $record])),
                                TextEntry::make('username')
                                    ->label('Identifiant')
                                    ->placeholder('—'),
                            ]),
                    ]),
            ]);
    }

    private static function membersCount(Folder $record): string
    {
        $count = $record->profiles()->count();

        return $count.' '.($count > 1 ? 'profils' : 'profil');
    }
}
