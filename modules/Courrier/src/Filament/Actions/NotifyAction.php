<?php

declare(strict_types=1);

namespace AcMarche\Courrier\Filament\Actions;

use AcMarche\Courrier\Jobs\NotifyIncomingMailJob;
use AcMarche\Courrier\Models\IncomingMail;
use AcMarche\Courrier\Repository\RecipientRepository;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Filament\Support\Colors\Color;

final class NotifyAction
{
    /**
     * Notify the recipients of the courrier again, even when it was already
     * notified — after its recipients changed, for instance. Reserved to the
     * administrators who send the daily notifications, and never offered on a
     * draft, which no one has checked yet.
     */
    public static function make(): Action
    {
        return Action::make('notify')
            ->label('Notifier les destinataires')
            ->icon('tabler-mail-forward')
            ->color(Color::Pink)
            ->visible(fn (IncomingMail $record): bool => ! $record->is_draft
                && Gate::check('courrier-administrator'))
            ->modalHeading('Notifier les destinataires')
            ->modalDescription(fn (IncomingMail $record): string => sprintf(
                'Le courrier sera envoyé à %d destinataire(s), même s\'il a déjà été notifié.',
                RecipientRepository::addressedBy($record)->count(),
            ))
            ->modalSubmitActionLabel('Envoyer')
            ->schema([
                Textarea::make('note')
                    ->label('Message')
                    ->helperText('Ajouté en tête de la notification.')
                    ->rows(4),
            ])
            ->action(function (array $data, IncomingMail $record): void {
                if (RecipientRepository::addressedBy($record)->isEmpty()) {
                    Notification::make()
                        ->title('Aucun destinataire')
                        ->body('Ce courrier n\'est adressé à aucun destinataire disposant d\'une adresse email.')
                        ->warning()
                        ->send();

                    return;
                }

                NotifyIncomingMailJob::dispatch($record->id, $data['note'] ?? null, self::senderAddress());

                Notification::make()
                    ->title('Notification en cours d\'envoi')
                    ->body('Les destinataires seront notifiés en arrière-plan.')
                    ->success()
                    ->send();
            });
    }

    /**
     * The admin sending the notification, resolved here because the queued job
     * runs without an authenticated user.
     */
    private static function senderAddress(): ?Address
    {
        $user = Auth::user();

        return $user instanceof User
            ? new Address($user->email, $user->fullNameAsString())
            : null;
    }
}
