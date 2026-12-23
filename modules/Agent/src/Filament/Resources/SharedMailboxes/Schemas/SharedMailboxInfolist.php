<?php

declare(strict_types=1);

namespace AcMarche\Agent\Filament\Resources\SharedMailboxes\Schemas;

use AcMarche\Agent\Filament\Resources\Profiles\ProfileResource;
use AcMarche\Agent\Models\Profile;
use AcMarche\Agent\Models\SharedMailbox;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class SharedMailboxInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Mailbox')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('email')
                            ->label('Email')
                            ->copyable(),
                        TextEntry::make('name')
                            ->label('Nom')
                            ->placeholder('—'),
                        TextEntry::make('description')
                            ->label('Description')
                            ->placeholder('—'),
                    ]),
                Section::make('Membres')
                    ->description(fn (SharedMailbox $record): string => $record->is_service
                        ? 'Mailbox de service : les membres sont gérés manuellement, dans la fiche de chaque profil.'
                        : 'Seuls les agents ayant un profil sont affichés, pas les autres adresses de la liste.')
                    ->schema([
                        RepeatableEntry::make('profiles')
                            ->hiddenLabel()
                            ->placeholder('Aucun profil n\'est lié à cette mailbox.')
                            ->state(fn (SharedMailbox $record) => $record->profiles()
                                ->orderBy('last_name')
                                ->orderBy('first_name')
                                ->get())
                            ->columns(3)
                            ->schema([
                                TextEntry::make('full_name')
                                    ->label('Nom')
                                    ->state(fn (Profile $record): string => $record->fullName())
                                    ->url(fn (Profile $record): string => ProfileResource::getUrl('view', ['record' => $record])),
                                TextEntry::make('username')
                                    ->label('Identifiant')
                                    ->placeholder('—'),
                                TextEntry::make('status')
                                    ->label('Statut')
                                    ->badge()
                                    ->state(fn (Profile $record): string => $record->pivot->pivotParent->linkStatus((bool) $record->pivot->suggestion))
                                    ->color(fn (string $state): string => match ($state) {
                                        'Suggéré' => 'warning',
                                        'Géré manuellement' => 'gray',
                                        default => 'success',
                                    }),
                            ]),
                    ]),
            ]);
    }
}
