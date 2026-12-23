<?php

declare(strict_types=1);

namespace AcMarche\Agent\Filament\Resources\SharedMailboxes\Pages;

use AcMarche\Agent\Filament\Resources\SharedMailboxes\SharedMailboxResource;
use AcMarche\Agent\Ldap\MailboxSynchronizer;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Override;

final class ListSharedMailboxes extends ListRecords
{
    #[Override]
    protected static string $resource = SharedMailboxResource::class;

    public function getSubheading(): string
    {
        return 'Synchronisées chaque jour avec les listes de diffusion de l\'Active Directory.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')
                ->label('Synchroniser')
                ->icon(Heroicon::OutlinedArrowPath)
                ->requiresConfirmation()
                ->modalHeading('Synchroniser avec l\'Active Directory ?')
                ->modalDescription('Les mailboxes dont la liste n\'existe plus dans l\'Active Directory seront supprimées, et les mailboxes de chaque profil seront remplacées par les listes dont son adresse est membre. Les suggestions sont conservées.')
                ->action(function (MailboxSynchronizer $synchronizer): void {
                    $result = $synchronizer->sync();

                    Notification::make()
                        ->title($result->succeeded() ? 'Mailboxes synchronisées' : 'Synchronisation impossible')
                        ->body(implode("\n", $result->summary()))
                        ->status($result->succeeded() ? 'success' : 'danger')
                        ->send();
                }),
        ];
    }
}
