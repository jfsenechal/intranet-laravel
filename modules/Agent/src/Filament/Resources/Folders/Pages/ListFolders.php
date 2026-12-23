<?php

declare(strict_types=1);

namespace AcMarche\Agent\Filament\Resources\Folders\Pages;

use AcMarche\Agent\Filament\Resources\Folders\FolderResource;
use AcMarche\Agent\Ldap\FolderSynchronizer;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Override;

final class ListFolders extends ListRecords
{
    #[Override]
    protected static string $resource = FolderResource::class;

    public function getSubheading(): string
    {
        return 'Synchronisés chaque jour avec les groupes de l\'Active Directory.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')
                ->label('Synchroniser')
                ->icon(Heroicon::OutlinedArrowPath)
                ->requiresConfirmation()
                ->modalHeading('Synchroniser avec l\'Active Directory ?')
                ->modalDescription('Les dossiers dont le groupe n\'existe plus dans l\'Active Directory seront supprimés, et les dossiers de chaque profil seront remplacés par les groupes de son compte.')
                ->action(function (FolderSynchronizer $synchronizer): void {
                    $result = $synchronizer->sync();

                    Notification::make()
                        ->title($result->succeeded() ? 'Dossiers synchronisés' : 'Synchronisation impossible')
                        ->body(implode("\n", $result->summary()))
                        ->status($result->succeeded() ? 'success' : 'danger')
                        ->send();
                }),
        ];
    }
}
