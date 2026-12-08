<?php

declare(strict_types=1);

namespace AcMarche\Agent\Filament\Actions;

use AcMarche\Agent\Filament\Resources\Profiles\Pages\EditProfile;
use AcMarche\Agent\Models\Profile;
use AcMarche\Agent\Models\ProfileHardware;
use AcMarche\Agent\Models\ProfilePhone;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Copies a profile as a template for a new agent. The username, the employee link,
 * the uuid and the phone numbers belong to the original agent and are never copied.
 */
final class CopyProfileAction
{
    public static function make(): ReplicateAction
    {
        return ReplicateAction::make('copyProfile')
            ->label('Copier')
            ->icon(Heroicon::DocumentDuplicate)
            ->color('gray')
            ->visible(fn (): bool => Auth::user()?->can('create', Profile::class) === true)
            ->modalHeading(fn (Profile $record): string => 'Copier le profil de '.$record->fullName())
            ->modalDescription('Le nom d\'utilisateur et les numéros de téléphone ne sont pas copiés. Les accès, le matériel, la téléphonie, les applications et les dossiers sont repris.')
            ->modalSubmitActionLabel('Copier')
            ->excludeAttributes(['username', 'employee_id', 'uuid'])
            ->schema([
                TextInput::make('last_name')
                    ->label('Nom')
                    ->required()
                    ->maxLength(255),
                TextInput::make('first_name')
                    ->label('Prénom')
                    ->required()
                    ->maxLength(255),
            ])
            ->beforeReplicaSaved(function (Profile $replica): void {
                $replica->username = null;
                $replica->employee_id = null;
                $replica->uuid = (string) Str::uuid();
            })
            ->after(function (Profile $replica, Profile $record): void {
                if ($record->phone instanceof ProfilePhone) {
                    $replica->phone()->save($record->phone->replicate(['profile_id', 'existing_number', 'mobile_number']));
                }

                if ($record->hardware instanceof ProfileHardware) {
                    $replica->hardware()->save($record->hardware->replicate(['profile_id']));
                }

                $replica->externalApplications()->sync($record->externalApplications()->pluck('external_applications.id'));
                $replica->folders()->sync($record->folders()->pluck('folders.id'));
            })
            ->successNotificationTitle('Profil copié')
            ->successRedirectUrl(fn (Profile $replica): string => EditProfile::getUrl(['record' => $replica], panel: 'agent-panel'));
    }
}
