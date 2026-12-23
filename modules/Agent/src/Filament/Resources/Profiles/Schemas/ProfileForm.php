<?php

declare(strict_types=1);

namespace AcMarche\Agent\Filament\Resources\Profiles\Schemas;

use AcMarche\Agent\Filament\Forms\Components\FolderBrowser;
use AcMarche\Agent\Models\Profile;
use AcMarche\Agent\Models\SharedMailbox;
use AcMarche\Hrm\Models\Employee;
use AcMarche\Security\Models\Module;
use AcMarche\Security\Repository\UserRepository;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

final class ProfileForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Wizard::make([
                    Step::make('Agent')
                        ->icon(Heroicon::OutlinedUserCircle)
                        ->columns(2)
                        ->schema([
                            Select::make('username')
                                ->label('Utilisateur LDAP')
                                ->helperText('Lier à la LDAP si celle-ci existe')
                                ->options(UserRepository::listLdapUsersForSelect(withoutMail: true, withDisabled: true))
                                ->searchable(),
                            TextInput::make('location')
                                ->label('Dans quel local travaillera-t-il ?')
                                ->columnSpanFull(),
                            Select::make('supervisors')
                                ->label('Responsable(s)')
                                ->multiple()
                                ->searchable()
                                ->getSearchResultsUsing(fn (string $search): array => self::searchEmployees($search))
                                ->getOptionLabelsUsing(fn (array $values): array => self::employeeLabels($values))
                                ->afterStateHydrated(fn (Select $component, ?array $state) => $component->state(
                                    array_values(array_filter($state ?? [], filled(...)))
                                ))
                                ->columnSpanFull(),
                        ]),
                    Step::make('Email')
                        ->icon(Heroicon::OutlinedEnvelope)
                        ->schema([
                            Toggle::make('no_mail')
                                ->label('Pas de mail professionnel nécessaire')
                                ->helperText('Cet agent ne nécessite pas d’adresse e-mail personnelle.'),
                            CheckboxList::make('serviceMailboxes')
                                ->label('Mailboxes de service')
                                ->helperText('Gérées manuellement : l\'Active Directory ne contient pas les utilisateurs de ces mailboxes.')
                                ->options(fn (): array => SharedMailbox::query()->where('is_service', true)->orderBy('email')->pluck('email', 'id')->all())
                                ->afterStateHydrated(fn (CheckboxList $component, ?Profile $record) => $component->state(
                                    $record?->serviceMailboxes->modelKeys() ?? []
                                ))
                                ->dehydrated(false)
                                ->saveRelationshipsUsing(fn (Profile $record, ?array $state) => $record->syncServiceMailboxes($state ?? []))
                                ->columns(2)
                                ->searchable(),
                            CheckboxList::make('suggestedMailboxes')
                                ->label('Mailboxes partagées')
                                ->helperText('Les mailboxes dont le compte est déjà membre sont cochées et ne se modifient que dans l\'Active Directory. En cocher une autre est une suggestion pour l\'informatique : elle reste affichée sur la fiche jusqu\'à ce que l\'adresse du compte soit ajoutée à la liste dans l\'Active Directory.')
                                ->options(fn (): array => SharedMailbox::query()->where('is_service', false)->orderBy('email')->pluck('email', 'id')->all())
                                ->descriptions(fn (?Profile $record): array => $record?->grantedMailboxes
                                    ->mapWithKeys(fn (SharedMailbox $mailbox): array => [$mailbox->id => 'Déjà membre dans l\'Active Directory'])
                                    ->all() ?? [])
                                ->afterStateHydrated(fn (CheckboxList $component, ?Profile $record) => $component->state(
                                    $record?->grantedMailboxes->concat($record->suggestedMailboxes)->modelKeys() ?? []
                                ))
                                ->disableOptionWhen(fn (string $value, ?Profile $record): bool => $record?->grantedMailboxes->contains((int) $value) ?? false)
                                // By default a checked option that is disabled fails the validation.
                                ->in(fn (CheckboxList $component): array => array_keys($component->getOptions()))
                                ->dehydrated(false)
                                ->saveRelationshipsUsing(fn (Profile $record, ?array $state) => $record->syncSuggestedMailboxes($state ?? []))
                                ->columns(2)
                                ->searchable(),
                        ]),
                    Step::make('Téléphonie')
                        ->icon(Heroicon::OutlinedPhone)
                        ->schema([
                            Fieldset::make('Téléphonie')
                                ->relationship('phone')
                                ->columns(2)
                                ->schema([
                                    TextInput::make('existing_number')
                                        ->label('Numéro de téléphone')
                                        ->helperText("Reprise d'un numéro existant ?"),
                                    TextInput::make('mobile_number')
                                        ->label('Numéro de mobile professionnel')
                                        ->tel()
                                        ->helperText('Format: +32475886322'),
                                    Toggle::make('new_number')
                                        ->label('Nouveau téléphone nécessaire ?'),
                                    Toggle::make('external_number')
                                        ->label('Numéro direct')
                                        ->helperText("Doit-il être accessible depuis l'extérieur ?"),
                                ]),
                        ]),
                    Step::make('Matériel')
                        ->icon(Heroicon::OutlinedComputerDesktop)
                        ->schema([
                            Fieldset::make('Matériel informatique')
                                ->relationship('hardware')
                                ->columns(2)
                                ->schema([
                                    TextInput::make('existing_pc')
                                        ->label('Numéro de ce PC')
                                        ->helperText("Utilisation d'un PC existant ?, si oui indiquez son numéro"),
                                    Select::make('new_pc')
                                        ->label('Nouveau PC nécessaire ?')
                                        ->options([
                                            'Non' => 'Non',
                                            'Oui' => 'Oui',
                                            'Oui, un portable' => 'Oui, un portable',
                                        ]),
                                    Toggle::make('vpn')
                                        ->label('L\'agent fera-t-il du télétravail ?')
                                        ->helperText('Si oui, il aura besoin d\'un VPN'),
                                    Textarea::make('other')
                                        ->label('Autre matériel')
                                        ->rows(5)
                                        ->columnSpanFull(),
                                ]),
                        ]),
                    Step::make('Applications')
                        ->icon(Heroicon::OutlinedKey)
                        ->schema([
                            CheckboxList::make('externalApplications')
                                ->label('Applications externes')
                                ->relationship('externalApplications', 'name')
                                ->columns(2)
                                ->searchable()
                                ->bulkToggleable(),
                        ]),
                    Step::make('Modules')
                        ->icon(Heroicon::OutlinedDocumentText)
                        ->schema([
                            CheckboxList::make('modules')
                                ->label('Modules de l\'inttranet')
                                ->options(fn (): array => Module::query()
                                    ->where('is_public', false)
                                    ->orderBy('name')
                                    ->get()
                                    ->mapWithKeys(fn (Module $module): array => [
                                        $module->id => $module->description !== null && $module->description !== ''
                                            ? $module->name.' <span class="text-sm text-gray-500 dark:text-gray-400">('.e($module->description).')</span>'
                                            : $module->name,
                                    ])
                                    ->all())
                                ->allowHtml()
                                ->columns(2)
                                ->searchable()
                                ->bulkToggleable(),

                        ]),
                    Step::make('Dossiers')
                        ->icon(Heroicon::OutlinedFolder)
                        ->schema([
                            FolderBrowser::make('suggestedFolders')
                                ->label('Dossiers partagés')
                                ->helperText('Les dossiers dont le compte est déjà membre sont affichés et ne se modifient que dans l\'Active Directory. En ajouter un autre est une suggestion pour l\'informatique : elle reste affichée sur la fiche jusqu\'à ce que le compte soit ajouté au groupe dans l\'Active Directory.')
                                ->relationship('suggestedFolders')
                                ->lockedRelationship('grantedFolders')
                                ->saveRelationshipsUsing(fn (Profile $record, ?array $state) => $record->syncSuggestedFolders($state ?? [])),
                        ]),
                    Step::make('Remarques')
                        ->icon(Heroicon::OutlinedDocumentText)
                        ->schema([
                            Textarea::make('notes')
                                ->label('Remarques')
                                ->rows(5)
                                ->columnSpanFull(),
                        ]),
                ])
                    ->skippable()
                    ->persistStepInQueryString()
                    ->columnSpanFull(),
            ]);
    }

    /**
     * @return array<int, string>
     */
    private static function searchEmployees(string $search): array
    {
        return Employee::query()
            ->where(fn ($query) => $query
                ->where('last_name', 'like', "%{$search}%")
                ->orWhere('first_name', 'like', "%{$search}%"))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (Employee $employee): array => [$employee->getKey() => self::employeeLabel($employee)])
            ->all();
    }

    /**
     * @param  array<int, string|int>  $ids
     * @return array<int, string>
     */
    private static function employeeLabels(array $ids): array
    {
        return Employee::query()
            ->whereKey($ids)
            ->get()
            ->mapWithKeys(fn (Employee $employee): array => [$employee->getKey() => self::employeeLabel($employee)])
            ->all();
    }

    private static function employeeLabel(Employee $employee): string
    {
        return mb_trim($employee->last_name.' '.$employee->first_name);
    }
}
