<?php

declare(strict_types=1);

namespace AcMarche\Agent\Ldap;

use AcMarche\Agent\Models\SharedMailbox;
use AcMarche\Security\Ldap\EntryLdap;
use AcMarche\Security\Ldap\UserLdap;
use AcMarche\Security\Repository\LdapRepository;
use Closure;
use Illuminate\Support\Facades\DB;
use LdapRecord\Query\Collection;

/**
 * Mirrors the mail lists of security.ldap.lists_dn and the service mailboxes of
 * security.ldap.services_dn into the shared_mailboxes table. A mailbox whose entry is gone from the directory is deleted, and so are its links to the profiles.
 *
 * Mailboxes are matched on the objectGUID, so a list whose address changed keeps its id. A
 * mailbox without objectGUID, carried over from the former profiles.emails, is matched once
 * on its address.
 *
 * Unlike the groups of the shared folders, these lists hold no member DN: their members are
 * mail addresses, stored in proxyAddresses. A profile is a member through the mail of its
 * account, directly or through another list. The other addresses (people outside the
 * organisation, accounts gone) match no profile and are ignored.
 *
 * The service mailboxes are accounts without members in the directory: their links to the
 * profiles are entered by hand and never touched, as suggestions are.
 *
 * Run by agent:sync-mailboxes and by the "Synchroniser" action of the mailboxes list. The
 * counters are reset on every run.
 */
final class MailboxSynchronizer
{
    private int $created = 0;

    private int $updated = 0;

    private int $deleted = 0;

    private bool $dryRun = false;

    /** @var Closure(string): void */
    private Closure $log;

    /**
     * @param  (Closure(string): void)|null  $log  receives one line per mailbox or profile changed
     */
    public function sync(bool $dryRun = false, ?Closure $log = null): DirectorySyncResult
    {
        $this->created = $this->updated = $this->deleted = 0;
        $this->dryRun = $dryRun;
        $this->log = $log ?? static function (string $line): void {};

        // Everything is read before the database is touched: an empty answer must never be
        // taken for "every list was deleted".
        $lists = LdapRepository::lists();
        if ($lists->isEmpty()) {
            return DirectorySyncResult::failed('No mail list found in LDAP, nothing synced.');
        }

        $services = LdapRepository::services();
        if ($services->isEmpty()) {
            return DirectorySyncResult::failed('No service mailbox found in LDAP, nothing synced.');
        }

        $addressesByUsername = $this->readUserAddresses();
        // The service mailboxes are accounts too: finding only them means the agents are missing.
        $serviceAddresses = $services
            ->map(fn (EntryLdap $service): string => self::normalizeAddress((string) $service->getFirstAttribute('mail')))
            ->all();
        if (array_diff($addressesByUsername, $serviceAddresses) === []) {
            return DirectorySyncResult::failed('No account with a mail address found in LDAP, nothing synced.');
        }

        $profilesChanged = 0;
        $work = function () use ($lists, $services, $addressesByUsername, &$profilesChanged): void {
            $profilesChanged = $this->write($lists, $services, $addressesByUsername);
        };

        // A failure must leave no half-synced table behind, unless the connection is
        // already inside a transaction (e.g. under test, where the PDO is shared).
        $connection = DB::connection('maria-agent');
        if ($connection->getPdo()->inTransaction()) {
            $work();
        } else {
            $connection->transaction($work);
        }

        return new DirectorySyncResult($this->created, $this->updated, $this->deleted, $profilesChanged, 'mailboxes');
    }

    /**
     * The bare lowercase address: some members were entered as "Name <address>".
     */
    private static function normalizeAddress(string $address): string
    {
        if (preg_match('/<([^<>]+)>/', $address, $matches) === 1) {
            $address = $matches[1];
        }

        return mb_strtolower(mb_trim($address));
    }

    /**
     * @param  Collection<int, EntryLdap>  $lists
     * @param  Collection<int, EntryLdap>  $services
     * @param  array<string, string>  $addressesByUsername
     * @return int the number of profiles changed
     */
    private function write(Collection $lists, Collection $services, array $addressesByUsername): int
    {
        $seenIds = [];
        $idsByAddress = [];
        $membersByAddress = [];

        foreach ($lists as $list) {
            $mailbox = $this->upsert($list, isService: false);
            $seenIds[] = $mailbox->id;
            $idsByAddress[$mailbox->email] = $mailbox->id;
            $membersByAddress[$mailbox->email] = array_values(array_filter(array_map(
                self::normalizeAddress(...),
                (array) $list->getAttribute('proxyaddresses'),
            )));
        }

        foreach ($services as $service) {
            $seenIds[] = $this->upsert($service, isService: true)->id;
        }

        $this->deleteMissing($seenIds);

        return ProfileLinkSynchronizer::sync(
            'sharedMailboxes',
            'grantedMailboxes',
            $addressesByUsername,
            GroupMembership::idsByMember($idsByAddress, $membersByAddress),
            $this->dryRun,
            $this->log(...),
        );
    }

    private function log(string $line): void
    {
        ($this->log)(($this->dryRun ? '[dry-run] ' : '').$line);
    }

    /**
     * sAMAccountName (lowercase) => mail address of every account that has one.
     *
     * @return array<string, string>
     */
    private function readUserAddresses(): array
    {
        $addresses = [];

        foreach (UserLdap::query()->select(['samaccountname', 'mail'])->paginate(1000) as $user) {
            $username = $user->getFirstAttribute('samaccountname');
            $address = self::normalizeAddress((string) $user->getFirstAttribute('mail'));
            if (filled($username) && $address !== '') {
                $addresses[mb_strtolower((string) $username)] = $address;
            }
        }

        return $addresses;
    }

    private function upsert(EntryLdap $entry, bool $isService): SharedMailbox
    {
        $guid = $entry->getConvertedGuid();
        $email = self::normalizeAddress((string) $entry->getFirstAttribute('mail'));

        $mailbox = SharedMailbox::query()->where('ldap_guid', $guid)->first()
            ?? SharedMailbox::query()->whereNull('ldap_guid')->where('email', $email)->first()
            ?? new SharedMailbox;

        $mailbox->fill([
            'ldap_guid' => $guid,
            'email' => $email,
            'name' => $entry->getFirstAttribute('cn'),
            'description' => $entry->getFirstAttribute('description'),
            'is_service' => $isService,
        ]);

        if (! $mailbox->exists) {
            $this->log('Creating '.$email);
            $this->created++;
        } elseif ($mailbox->isDirty()) {
            $this->log('Updating '.$email);
            $this->updated++;
        }

        if (! $this->dryRun) {
            $mailbox->save();
        }

        return $mailbox;
    }

    /**
     * The links to the profiles, suggestions included, are deleted by the foreign key.
     *
     * @param  list<int|null>  $seenIds  null for a mailbox a dry run did not create
     */
    private function deleteMissing(array $seenIds): void
    {
        $missing = SharedMailbox::query()
            ->whereKeyNot(array_values(array_filter($seenIds)))
            ->get(['id', 'email']);

        foreach ($missing as $mailbox) {
            $this->log('Deleting '.$mailbox->email);
        }

        $this->deleted = $missing->count();

        if (! $this->dryRun && $missing->isNotEmpty()) {
            SharedMailbox::query()->whereKey($missing->modelKeys())->delete();
        }
    }
}
