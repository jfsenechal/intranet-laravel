<?php

declare(strict_types=1);

namespace AcMarche\Agent\Console\Commands;

use AcMarche\Agent\Ldap\FolderLdap;
use AcMarche\Agent\Models\Folder;
use AcMarche\Agent\Models\Profile;
use AcMarche\Security\Ldap\UserLdap;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use LdapRecord\Query\Collection;
use Override;
use Symfony\Component\Console\Command\Command as SfCommand;

/**
 * Mirrors the groups of the OUs listed in agent.ldap_folder_bases into the folders table:
 * each OU becomes a root folder and its groups its children. A folder whose group is gone
 * from the directory is deleted, and so are its links to the profiles.
 *
 * Folders are matched on the objectGUID, so a group renamed in the directory keeps its id
 * and the profiles it is granted to.
 *
 * Then the folders of every profile are set to the groups its account is a member of,
 * directly or through another synced group: profile folders are read-only in the panel.
 */
final class SyncFoldersCommand extends Command
{
    /**
     * @var string
     */
    #[Override]
    protected $signature = 'agent:sync-folders {--dry-run : Show what would change without writing}';

    /**
     * @var string
     */
    #[Override]
    protected $description = 'Sync the shared folders, and the folders of each profile, with the groups of Active Directory';

    private int $created = 0;

    private int $updated = 0;

    private int $profilesChanged = 0;

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $branches = $this->readBranches();
        if ($branches === null) {
            return SfCommand::FAILURE;
        }

        $userDnsByUsername = $this->readUserDns();
        if ($userDnsByUsername === []) {
            $this->error('No account found in LDAP, nothing synced.');

            return SfCommand::FAILURE;
        }

        $work = function () use ($branches, $userDnsByUsername, $dryRun): void {
            $seenGuids = [];
            $folderIdsByGroupDn = [];
            $memberDnsByGroupDn = [];

            foreach ($branches as ['branch' => $branch, 'groups' => $groups]) {
                $root = $this->upsert($branch, (string) $branch->getFirstAttribute('ou'), null, $dryRun);
                $seenGuids[] = $root->ldap_guid;

                foreach ($groups as $group) {
                    $folder = $this->upsert($group, (string) $group->getFirstAttribute('cn'), $root->id, $dryRun);
                    $seenGuids[] = $folder->ldap_guid;

                    $groupDn = self::normalizeDn((string) $group->getDn());
                    $folderIdsByGroupDn[$groupDn] = $folder->id;
                    $memberDnsByGroupDn[$groupDn] = array_map(
                        self::normalizeDn(...),
                        array_values((array) $group->getAttribute('member')),
                    );
                }
            }

            $this->deleteMissing($seenGuids, $dryRun);

            $this->syncProfiles(
                $userDnsByUsername,
                self::folderIdsByMemberDn($folderIdsByGroupDn, $memberDnsByGroupDn),
                $dryRun,
            );
        };

        // A failure must leave no half-synced table behind, unless the connection is
        // already inside a transaction (e.g. under test, where the PDO is shared).
        $connection = DB::connection('maria-agent');
        if ($connection->getPdo()->inTransaction()) {
            $work();
        } else {
            $connection->transaction($work);
        }

        $this->info(($dryRun ? '[dry-run] ' : '').$this->created.' created, '.$this->updated.' updated.');
        $this->info(($dryRun ? '[dry-run] ' : '').$this->profilesChanged.' profile(s) with changed folders.');

        return SfCommand::SUCCESS;
    }

    /**
     * Member DN => ids of the folders it reaches. A member of a group that is itself a member
     * of another synced group reaches both folders, as Active Directory grants both shares.
     * A nested group outside the synced OUs is not followed: none exists today.
     *
     * @param  array<string, int|null>  $folderIdsByGroupDn
     * @param  array<string, list<string>>  $memberDnsByGroupDn
     * @return array<string, list<int>>
     */
    private static function folderIdsByMemberDn(array $folderIdsByGroupDn, array $memberDnsByGroupDn): array
    {
        $folderIdsByMemberDn = [];

        foreach ($folderIdsByGroupDn as $groupDn => $folderId) {
            if ($folderId === null) {
                continue;
            }

            foreach (self::expandMembers($groupDn, $memberDnsByGroupDn, []) as $memberDn) {
                $folderIdsByMemberDn[$memberDn][] = $folderId;
            }
        }

        return $folderIdsByMemberDn;
    }

    /**
     * The members of a group that are not synced groups themselves, nested groups expanded.
     *
     * @param  array<string, list<string>>  $memberDnsByGroupDn
     * @param  array<string, true>  $visited  guards against groups nested in a loop
     * @return list<string>
     */
    private static function expandMembers(string $groupDn, array $memberDnsByGroupDn, array $visited): array
    {
        $visited[$groupDn] = true;
        $members = [];

        foreach ($memberDnsByGroupDn[$groupDn] ?? [] as $memberDn) {
            if (! array_key_exists($memberDn, $memberDnsByGroupDn)) {
                $members[] = $memberDn;
            } elseif (! isset($visited[$memberDn])) {
                array_push($members, ...self::expandMembers($memberDn, $memberDnsByGroupDn, $visited));
            }
        }

        return array_values(array_unique($members));
    }

    private static function normalizeDn(string $dn): string
    {
        return mb_strtolower($dn);
    }

    /**
     * Everything is read before the database is touched: a branch missing from the directory,
     * or an unreachable directory, must never be taken for "every group was deleted".
     *
     * @return list<array{branch: FolderLdap, groups: Collection<int, FolderLdap>}>|null
     */
    private function readBranches(): ?array
    {
        $branches = [];

        foreach ((array) config('agent.ldap_folder_bases') as $baseDn) {
            $branch = FolderLdap::query()->find($baseDn);
            if (! $branch instanceof FolderLdap || $branch->getConvertedGuid() === null) {
                $this->error('Branch '.$baseDn.' not found in LDAP, nothing synced.');

                return null;
            }

            $branches[] = [
                'branch' => $branch,
                'groups' => FolderLdap::query()->in($baseDn)->whereEquals('objectclass', 'group')->get(),
            ];
        }

        return $branches;
    }

    private function upsert(FolderLdap $entry, string $name, ?int $parentId, bool $dryRun): Folder
    {
        $folder = Folder::query()->firstOrNew(['ldap_guid' => $entry->getConvertedGuid()]);
        $folder->fill([
            'name' => $name,
            'description' => $entry->getFirstAttribute('description'),
            'parent_id' => $parentId,
        ]);

        if (! $folder->exists) {
            $this->line(($dryRun ? '[dry-run] ' : '').'Creating '.$name);
            $this->created++;
        } elseif ($folder->isDirty()) {
            $this->line(($dryRun ? '[dry-run] ' : '').'Updating '.$name);
            $this->updated++;
        }

        if (! $dryRun) {
            $folder->save();
        }

        return $folder;
    }

    /**
     * profile_folder has no foreign key on folder_id in production (the table was renamed from
     * the legacy agent_dossier), so the links are removed explicitly.
     *
     * @param  list<string|null>  $seenGuids
     */
    private function deleteMissing(array $seenGuids, bool $dryRun): void
    {
        $missing = Folder::query()
            ->where(fn ($query) => $query
                ->whereNull('ldap_guid')
                ->orWhereNotIn('ldap_guid', array_filter($seenGuids)))
            ->get(['id', 'name']);

        foreach ($missing as $folder) {
            $this->line(($dryRun ? '[dry-run] ' : '').'Deleting '.$folder->name);
        }

        $this->info(($dryRun ? '[dry-run] ' : '').$missing->count().' deleted.');

        if ($dryRun || $missing->isEmpty()) {
            return;
        }

        $ids = $missing->modelKeys();
        DB::connection('maria-agent')->table('profile_folder')->whereIn('folder_id', $ids)->delete();
        Folder::query()->whereIn('id', $ids)->delete();
    }

    /**
     * sAMAccountName (lowercase) => DN of every account, read in one paged query rather than
     * one lookup per profile.
     *
     * @return array<string, string>
     */
    private function readUserDns(): array
    {
        $userDns = [];

        foreach (UserLdap::query()->select(['samaccountname'])->paginate(1000) as $user) {
            $username = $user->getFirstAttribute('samaccountname');
            if (filled($username)) {
                $userDns[mb_strtolower((string) $username)] = self::normalizeDn((string) $user->getDn());
            }
        }

        return $userDns;
    }

    /**
     * A profile without username, or whose account is gone from the directory, has no folder.
     *
     * @param  array<string, string>  $userDnsByUsername
     * @param  array<string, list<int>>  $folderIdsByMemberDn
     */
    private function syncProfiles(array $userDnsByUsername, array $folderIdsByMemberDn, bool $dryRun): void
    {
        Profile::query()
            ->with('folders:id')
            ->select(['id', 'username'])
            ->chunkById(200, function (EloquentCollection $profiles) use ($userDnsByUsername, $folderIdsByMemberDn, $dryRun): void {
                foreach ($profiles as $profile) {
                    $userDn = filled($profile->username)
                        ? ($userDnsByUsername[mb_strtolower($profile->username)] ?? null)
                        : null;

                    $expected = array_values(array_unique($userDn !== null ? ($folderIdsByMemberDn[$userDn] ?? []) : []));
                    $current = $profile->folders->modelKeys();

                    $attached = array_diff($expected, $current);
                    $detached = array_diff($current, $expected);
                    if ($attached === [] && $detached === []) {
                        continue;
                    }

                    $this->line(($dryRun ? '[dry-run] ' : '').'Profile '.($profile->username ?? '#'.$profile->id)
                        .': +'.count($attached).' -'.count($detached));
                    $this->profilesChanged++;

                    if (! $dryRun) {
                        $profile->folders()->sync($expected);
                    }
                }
            });
    }
}
