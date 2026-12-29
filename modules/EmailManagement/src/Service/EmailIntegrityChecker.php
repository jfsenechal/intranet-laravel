<?php

declare(strict_types=1);

namespace AcMarche\EmailManagement\Service;

use AcMarche\EmailManagement\Enums\EmailExtensionEnum;
use AcMarche\EmailManagement\Enums\IntegrityIssueEnum;
use AcMarche\EmailManagement\Enums\ListOuEnum;
use AcMarche\EmailManagement\Ldap\EmployeLdap;
use AcMarche\EmailManagement\Ldap\ListAliasLdap;
use AcMarche\EmailManagement\Models\Citoyen;
use AcMarche\EmailManagement\Models\VirtualUser;
use AcMarche\EmailManagement\Repository\EmployeLdapRepository;
use AcMarche\EmailManagement\Repository\ListLdapRepository;

/**
 * Cross-checks the addresses of the directory (employes, lists, services) and of the
 * citoyens database.
 *
 * Everything is read once and compared in memory: a few hundred directory entries and about
 * a thousand citoyens, which a single LDAP read per OU covers faster than one lookup per
 * list member. Addresses are compared lowercased and trimmed, as the mail server does.
 *
 * List members under a domain we do not manage (gmail.com, ...) cannot be verified and
 * are skipped.
 *
 * @phpstan-type Owner array{label: string, samaccountname: ?string, citoyen_id: ?int}
 * @phpstan-type Issue array{key: string, type: string, subject: string, detail: string, samaccountname: ?string, citoyen_id: ?int}
 */
final readonly class EmailIntegrityChecker
{
    public function __construct(
        private EmployeLdapRepository $employeLdapRepository,
        private ListLdapRepository $listLdapRepository,
    ) {}

    public static function normalize(?string $address): string
    {
        return mb_strtolower(mb_trim((string) $address));
    }

    /**
     * @return array<string, Issue> keyed by a stable hash of the issue, so table rows keep their identity
     */
    public function check(): array
    {
        /** @var array<string, array<string, Owner>> $owners address => owner key => owner */
        $owners = [];
        /** @var array<string, string> $disabledAddresses address => samaccountname */
        $disabledAddresses = [];
        $issues = [];

        foreach ($this->employeLdapRepository->all() as $employe) {
            $this->collectEmploye($employe, $owners, $disabledAddresses, $issues);
        }

        /** @var array<int, array{cn: string, ou: ListOuEnum, members: array<int, string>}> $lists */
        $lists = [];

        foreach (ListOuEnum::cases() as $ou) {
            if (blank($ou->baseDn())) {
                continue;
            }

            foreach ($this->listLdapRepository->all($ou) as $list) {
                $lists[] = $this->collectList($list, $ou, $owners, $issues);
            }
        }

        $this->collectCitoyens($owners, $issues);

        foreach ($owners as $address => $addressOwners) {
            if (count($addressOwners) > 1) {
                $this->addIssue(
                    $issues,
                    IntegrityIssueEnum::DuplicateAddress,
                    $address,
                    implode(' ; ', array_column($addressOwners, 'label')),
                    ...$this->firstLinks($addressOwners),
                );
            }
        }

        foreach ($lists as $list) {
            $this->checkMembers($list, $owners, $disabledAddresses, $issues);
        }

        return $issues;
    }

    /**
     * The addresses an employe answers to: its mail and its proxyAddresses aliases, with the
     * smtp: prefix Active Directory may put in front of the latter.
     *
     * @param  array<string, array<string, Owner>>  $owners
     * @param  array<string, string>  $disabledAddresses
     * @param  array<string, Issue>  $issues
     */
    private function collectEmploye(EmployeLdap $employe, array &$owners, array &$disabledAddresses, array &$issues): void
    {
        $samAccountName = (string) $employe->getFirstAttribute('samaccountname');
        $mail = self::normalize($employe->getFirstAttribute('mail'));

        $addresses = array_map(
            fn (string $alias): string => self::normalize(preg_replace('/^smtp:/i', '', $alias)),
            (array) $employe->getAttribute('proxyaddresses'),
        );

        if ($mail !== '') {
            array_unshift($addresses, $mail);

            if (EmailExtensionEnum::fromAddress($mail) === null) {
                $this->addIssue($issues, IntegrityIssueEnum::UnknownDomain, $mail, "Employé {$samAccountName}", samAccountName: $samAccountName);
            }
        }

        $owner = ['label' => "Employé {$samAccountName}", 'samaccountname' => $samAccountName, 'citoyen_id' => null];
        $isDisabled = $employe->isDisabled();

        foreach (array_unique(array_filter($addresses)) as $address) {
            $owners[$address]['employe:'.$samAccountName] = $owner;

            if ($isDisabled) {
                $disabledAddresses[$address] = $samAccountName;
            }
        }
    }

    /**
     * @param  array<string, array<string, Owner>>  $owners
     * @param  array<string, Issue>  $issues
     * @return array{cn: string, ou: ListOuEnum, members: array<int, string>}
     */
    private function collectList(ListAliasLdap $list, ListOuEnum $ou, array &$owners, array &$issues): array
    {
        $cn = (string) $list->getFirstAttribute('cn');
        $mail = self::normalize($list->getFirstAttribute('mail'));
        $label = "{$ou->getLabel()} {$cn}";

        if ($mail === '') {
            $this->addIssue($issues, IntegrityIssueEnum::ListWithoutAddress, $cn, (string) $list->getDn());
        } else {
            $owners[$mail]['list:'.$ou->value.':'.$cn] = ['label' => $label, 'samaccountname' => null, 'citoyen_id' => null];
        }

        return ['cn' => $cn, 'ou' => $ou, 'members' => $this->listLdapRepository->getMembers($list)];
    }

    /**
     * Only id, mail and homeDirectory are read, through the base query builder: the encrypted
     * personal data casts are not needed here and would decrypt a thousand rows for nothing.
     *
     * @param  array<string, array<string, Owner>>  $owners
     * @param  array<string, Issue>  $issues
     */
    private function collectCitoyens(array &$owners, array &$issues): void
    {
        $citoyens = Citoyen::query()->toBase()->get(['id', 'mail', 'homeDirectory']);
        $citoyenAddresses = [];

        foreach ($citoyens as $citoyen) {
            $id = (int) $citoyen->id;
            $mail = self::normalize($citoyen->mail);
            $citoyenAddresses[$mail] = true;

            $owners[$mail]['citoyen:'.$id] = ['label' => "Citoyen {$citoyen->mail}", 'samaccountname' => null, 'citoyen_id' => $id];

            if ($citoyen->mail !== $mail) {
                $this->addIssue($issues, IntegrityIssueEnum::CitoyenAddressCase, (string) $citoyen->mail, "Attendu : {$mail}", citoyenId: $id);
            }

            $expectedHome = Citoyen::homeDirectoryFor((string) $citoyen->mail);

            if ($citoyen->homeDirectory !== $expectedHome) {
                $this->addIssue(
                    $issues,
                    IntegrityIssueEnum::CitoyenHomeDirectory,
                    (string) $citoyen->mail,
                    sprintf('« %s » au lieu de « %s »', $citoyen->homeDirectory ?? '', $expectedHome),
                    citoyenId: $id,
                );
            }
        }

        foreach (VirtualUser::query()->toBase()->pluck('username') as $username) {
            if (! isset($citoyenAddresses[self::normalize($username)])) {
                $this->addIssue($issues, IntegrityIssueEnum::LoginWithoutCitoyen, (string) $username, 'Aucune fiche citoyen ne porte cette adresse.');
            }
        }
    }

    /**
     * @param  array{cn: string, ou: ListOuEnum, members: array<int, string>}  $list
     * @param  array<string, array<string, Owner>>  $owners
     * @param  array<string, string>  $disabledAddresses
     * @param  array<string, Issue>  $issues
     */
    private function checkMembers(array $list, array $owners, array $disabledAddresses, array &$issues): void
    {
        $subject = "{$list['ou']->getLabel()} {$list['cn']}";
        $seen = [];

        foreach ($list['members'] as $member) {
            $address = self::normalize($member);

            if (isset($seen[$address])) {
                $this->addIssue($issues, IntegrityIssueEnum::RepeatedListMember, $subject, $member);

                continue;
            }

            $seen[$address] = true;

            if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                $this->addIssue($issues, IntegrityIssueEnum::InvalidListMember, $subject, "« {$member} »");

                continue;
            }

            if (EmailExtensionEnum::fromAddress($address) === null) {
                continue;
            }

            if (! isset($owners[$address])) {
                $this->addIssue($issues, IntegrityIssueEnum::UnknownListMember, $subject, $member);

                continue;
            }

            if (isset($disabledAddresses[$address]) && count($owners[$address]) === 1) {
                $samAccountName = $disabledAddresses[$address];
                $this->addIssue($issues, IntegrityIssueEnum::DisabledListMember, $subject, "{$member} (compte {$samAccountName})", samAccountName: $samAccountName);
            }
        }
    }

    /**
     * The employe and citoyen a duplicate row links to: the first of each among its owners.
     *
     * @param  array<string, Owner>  $owners
     * @return array{samAccountName: ?string, citoyenId: ?int}
     */
    private function firstLinks(array $owners): array
    {
        $samAccountNames = array_filter(array_column($owners, 'samaccountname'));
        $citoyenIds = array_filter(array_column($owners, 'citoyen_id'));

        return [
            'samAccountName' => $samAccountNames === [] ? null : reset($samAccountNames),
            'citoyenId' => $citoyenIds === [] ? null : reset($citoyenIds),
        ];
    }

    /**
     * @param  array<string, Issue>  $issues
     */
    private function addIssue(
        array &$issues,
        IntegrityIssueEnum $type,
        string $subject,
        string $detail,
        ?string $samAccountName = null,
        ?int $citoyenId = null,
    ): void {
        $key = md5($type->value.'|'.$subject.'|'.$detail);

        $issues[$key] = [
            'key' => $key,
            'type' => $type->value,
            'subject' => $subject,
            'detail' => $detail,
            'samaccountname' => $samAccountName,
            'citoyen_id' => $citoyenId,
        ];
    }
}
