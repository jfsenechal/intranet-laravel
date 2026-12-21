<?php

declare(strict_types=1);

namespace AcMarche\EmailManagement\Filament\Schemas;

use AcMarche\EmailManagement\Enums\ListOuEnum;
use AcMarche\EmailManagement\Imap\ImapEmploye;
use AcMarche\EmailManagement\Ldap\ListAliasLdap;
use AcMarche\EmailManagement\Repository\ListLdapRepository;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class EmployeInfolist
{
    /**
     * @param  array{samaccountname: ?string, mail: ?string, homeDirectory?: ?string, disabled?: bool}  $employe  also the schema's state
     */
    public static function configure(Schema $schema, array $employe): Schema
    {
        return $schema
            ->components([
                Callout::make('Compte désactivé')
                    ->description("Ce compte est désactivé dans l'annuaire : l'employé ne peut plus se connecter à sa boîte mail.")
                    ->icon(Heroicon::NoSymbol)
                    ->danger()
                    ->visible($employe['disabled'] ?? false),
                Section::make('Identité')
                    ->columns()
                    ->components([
                        TextEntry::make('givenName')
                            ->label('Prénom'),
                        TextEntry::make('sn')
                            ->label('Nom'),
                        TextEntry::make('samaccountname')
                            ->label('Identifiant'),
                        TextEntry::make('dn')
                            ->label('DN'),
                        TextEntry::make('homeDirectory')
                            ->label('Répertoire')
                            ->visible(filled($employe['homeDirectory'] ?? null)),
                    ]),
                Section::make('Utilisation boîte mail')
                    ->columns()
                    ->components([
                        TextEntry::make('quota_usage')
                            ->label('Utilisation')
                            ->state(function () use ($employe): string {
                                $quotaInfo = self::getQuotaInfo($employe);

                                if ($quotaInfo === null) {
                                    return ($employe['disabled'] ?? false) ? 'Compte désactivé' : 'Quota indisponible';
                                }

                                $usageMo = round($quotaInfo['usage'] / 1024, 2);
                                $limitMo = round($quotaInfo['limit'] / 1024, 2);

                                return "{$usageMo} Mo / {$limitMo} Mo ({$quotaInfo['pourcentage']}%)";
                            }),
                        TextEntry::make('quota_percentage')
                            ->label('Pourcentage utilisé')
                            ->state(function () use ($employe): string {
                                $quotaInfo = self::getQuotaInfo($employe);

                                return $quotaInfo !== null ? $quotaInfo['pourcentage'].'%' : '-';
                            })
                            ->badge()
                            ->color(function () use ($employe): string {
                                $quotaInfo = self::getQuotaInfo($employe);

                                if ($quotaInfo === null) {
                                    return 'gray';
                                }

                                return match (true) {
                                    (float) $quotaInfo['pourcentage'] >= 90 => 'danger',
                                    (float) $quotaInfo['pourcentage'] >= 70 => 'warning',
                                    default => 'success',
                                };
                            }),
                    ]),
                Section::make('Membre de')
                    ->description("Les groupes de l'annuaire qui délivrent vers cette adresse")
                    ->columns()
                    ->components([
                        TextEntry::make('member_of_lists')
                            ->label(ListOuEnum::LISTS->getLabel())
                            ->state(fn (): array => self::memberOfLists($employe['mail'], ListOuEnum::LISTS))
                            ->badge()
                            ->color('gray')
                            ->placeholder('Aucune'),
                        TextEntry::make('member_of_services')
                            ->label(ListOuEnum::SERVICES->getLabel())
                            ->state(fn (): array => self::memberOfLists($employe['mail'], ListOuEnum::SERVICES))
                            ->badge()
                            ->color('gray')
                            ->placeholder('Aucun'),
                    ]),
            ]);
    }

    /**
     * The addresses of the groups of one OU that deliver to this address.
     *
     * A group is named by its own mail when it has one, and by its cn otherwise, the way the
     * list page names them. Returns an empty array when the employe has no address or the
     * directory is unreachable, so the entry renders its placeholder rather than throwing.
     *
     * Cached the same way and for the same reason as the quota: the page asks once per OU per
     * render, and a static cache would outlive the request under Octane.
     *
     * @return array<int, string>
     */
    private static function memberOfLists(?string $mail, ListOuEnum $ou): array
    {
        if ($mail === null || $mail === '') {
            return [];
        }

        return Cache::store('array')->remember(
            "employe-member-of:{$ou->value}:{$mail}",
            60,
            function () use ($mail, $ou): array {
                try {
                    return app(ListLdapRepository::class)
                        ->memberOfLists($ou, $mail)
                        ->map(
                            fn (ListAliasLdap $entry): string => $entry->getFirstAttribute(
                                'mail'
                            ) ?? $entry->getFirstAttribute('cn')
                        )
                        ->sort()
                        ->values()
                        ->all();
                } catch (Throwable) {
                    return [];
                }
            },
        );
    }

    /**
     * Returns null when IMAP is unconfigured or unreachable, so the quota entries degrade
     * to "Quota indisponible" rather than throwing, and for an account disabled in the
     * directory, whose mailbox login the mail server refuses.
     *
     * A failure is cached as false, because Cache::remember() never stores null: a refused
     * login costs the mail server's two-second delay, and three entries ask for the quota.
     *
     * Cached in the array store rather than a static property: this application runs
     * Octane, where static state persists across requests and would leak one employe's
     * quota into another's page.
     *
     * @param  array{samaccountname: ?string, disabled?: bool}  $employe
     * @return array{usage: int, limit: int, pourcentage: string}|null
     */
    private static function getQuotaInfo(array $employe): ?array
    {
        $samAccountName = $employe['samaccountname'];

        if ($samAccountName === null || $samAccountName === '' || ($employe['disabled'] ?? false)) {
            return null;
        }

        $imap = ImapEmploye::fromConfig();

        if (! $imap->isConfigured()) {
            return null;
        }

        $quota = Cache::store('array')->remember(
            'employe-quota:'.$samAccountName,
            60,
            function () use ($imap, $samAccountName): array|false {
                try {
                    return $imap->getQuota($samAccountName);
                } catch (Throwable) {
                    return false;
                }
            },
        );

        return $quota === false ? null : $quota;
    }
}
