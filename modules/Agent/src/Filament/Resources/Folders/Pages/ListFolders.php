<?php

declare(strict_types=1);

namespace AcMarche\Agent\Filament\Resources\Folders\Pages;

use AcMarche\Agent\Filament\Resources\Folders\FolderResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Override;
use Symfony\Component\Console\Command\Command as SfCommand;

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
                ->action(function (): void {
                    $exitCode = Artisan::call('agent:sync-folders');

                    Notification::make()
                        ->title($exitCode === SfCommand::SUCCESS ? 'Dossiers synchronisés' : 'Synchronisation impossible')
                        ->body(self::summary(Artisan::output()))
                        ->status($exitCode === SfCommand::SUCCESS ? 'success' : 'danger')
                        ->send();
                }),
        ];
    }

    /**
     * The command prints one line per folder, then its totals: only the totals and errors are kept.
     */
    private static function summary(string $output): string
    {
        return Str::of($output)
            ->explode("\n")
            ->map(fn (string $line): string => mb_trim($line))
            ->reject(fn (string $line): bool => $line === '' || Str::startsWith($line, ['Creating ', 'Updating ', 'Deleting ', 'Profile ']))
            ->implode("\n");
    }
}
