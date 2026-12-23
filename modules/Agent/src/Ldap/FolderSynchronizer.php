<?php

declare(strict_types=1);

namespace AcMarche\Agent\Ldap;

use AcMarche\Agent\Models\Folder;
use AcMarche\Agent\Models\Profile;
use AcMarche\Security\Ldap\UserLdap;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use LdapRecord\Query\Collection;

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
 * A folder an agent admin suggested (suggestion = true) is kept until the account joins the
 * group, then it becomes a regular link (suggestion = false).
 *
 * Run by agent:sync-folders and by the "Synchroniser" action of the folders list. Kept out of
 * the command so the panel does not go through Artisan: under Octane the console kernel, and
 * the command instance it holds, outlive the request. The counters are reset on every run.
 */
final class FolderSynchronizer
{
    private int $created = 0;

    private int $updated = 0;

    private int $deleted = 0;

    private int $profilesChanged = 0;

    private bool $dryRun = false;

    /** @var Closure(string): void */
    private Closure $log;

    /**
     * @param  (Closure(string): void)|null  $log  receives one line per folder or profile changed
     */
    public function sync(bool $dryRun = false, ?Closure $log = null): FolderSyncResult
    {
        $this->created = $this->updated = $this->deleted = $this->profilesChanged = 0;
        $this->dryRun = $dryRun;
        $this->log = $log ?? static function (string $line): void {};

        $branches = $this->readBranches();
        if (is_string($branches)) {
            return FolderSyncResult::failed($branches);
        }

        $userDnsByUsername = $this->readUserDns();
        if ($userDnsByUsername === []) {
            return FolderSyncResult::failed('No account found in LDAP, nothing synced.');
        }

        $work = function () use ($branches, $userDnsByUsername): void {
            $seenGuids = [];
            $folderIdsByGroupDn = [];
            $memberDnsByGroupDn = [];

            foreach ($branches as ['branch' => $branch, 'groups' => $groups]) {
                $root = $this->upsert($branch, (string) $branch->getFirstAttribute('ou'), null);
                $seenGuids[] = $root->ldap_guid;

                foreach ($groups as $group) {
                    $folder = $this->upsert($group, (string) $group->getFirstAttribute('cn'), $root->id);
                    $seenGuids[] = $folder->ldap_guid;

                    $groupDn = self::normalizeDn((string) $group->getDn());
                    $folderIdsByGroupDn[$groupDn] = $folder->id;
                    $memberDnsByGroupDn[$groupDn] = array_map(
                        self::normalizeDn(...),
                        array_values((array) $group->getAttribute('member')),
                    );
                }
            }

            $this->deleteMissing($seenGuids);

            $this->syncProfiles(
                $userDnsByUsername,
                self::folderIdsByMemberDn($folderIdsByGroupDn, $memberDnsByGroupDn),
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

        return new FolderSyncResult($this->created, $this->updated, $this->deleted, $this->profilesChanged);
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

    private function log(string $line): void
    {
        ($this->log)(($this->dryRun ? '[dry-run] ' : '').$line);
    }

    /**
     * Everything is read before the database is touched: a branch missing from the directory,
     * or an unreachable directory, must never be taken for "every group was deleted".
     *
     * @return list<array{branch: FolderLdap, groups: Collection<int, FolderLdap>}>|string the branches, or why they could not be read
     */
    private function readBranches(): array|string
    {
        $branches = [];

        foreach ((array) config('agent.ldap_folder_bases') as $baseDn) {
            $branch = FolderLdap::query()->find($baseDn);
            if (! $branch instanceof FolderLdap || $branch->getConvertedGuid() === null) {
                return 'Branch '.$baseDn.' not found in LDAP, nothing synced.';
            }

            $branches[] = [
                'branch' => $branch,
                'groups' => FolderLdap::query()->in($baseDn)->whereEquals('objectclass', 'group')->get(),
            ];
        }

        return $branches;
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

    private function upsert(FolderLdap $entry, string $name, ?int $parentId): Folder
    {
        $folder = Folder::query()->firstOrNew(['ldap_guid' => $entry->getConvertedGuid()]);
        $folder->fill([
            'name' => $name,
            'description' => $entry->getFirstAttribute('description'),
            'parent_id' => $parentId,
        ]);

        if (! $folder->exists) {
            $this->log('Creating '.$name);
            $this->created++;
        } elseif ($folder->isDirty()) {
            $this->log('Updating '.$name);
            $this->updated++;
        }

        if (! $this->dryRun) {
            $folder->save();
        }

        return $folder;
    }

    /**
     * profile_folder has no foreign key on folder_id in production (the table was renamed from
     * the legacy agent_dossier), so the links are removed explicitly, suggestions included.
     *
     * @param  list<string|null>  $seenGuids
     */
    private function deleteMissing(array $seenGuids): void
    {
        $missing = Folder::query()
            ->where(fn ($query) => $query
                ->whereNull('ldap_guid')
                ->orWhereNotIn('ldap_guid', array_filter($seenGuids)))
            ->get(['id', 'name']);

        foreach ($missing as $folder) {
            $this->log('Deleting '.$folder->name);
        }

        $this->deleted = $missing->count();

        if ($this->dryRun || $missing->isEmpty()) {
            return;
        }

        $ids = $missing->modelKeys();
        DB::connection('maria-agent')->table('profile_folder')->whereIn('folder_id', $ids)->delete();
        Folder::query()->whereIn('id', $ids)->delete();
    }

    /**
     * A profile without username, or whose account is gone from the directory, has no folder
     * from the directory: only its suggestions are kept.
     *
     * @param  array<string, string>  $userDnsByUsername
     * @param  array<string, list<int>>  $folderIdsByMemberDn
     */
    private function syncProfiles(array $userDnsByUsername, array $folderIdsByMemberDn): void
    {
        Profile::query()
            ->with('folders:id')
            ->select(['id', 'username'])
            ->chunkById(200, function (EloquentCollection $profiles) use ($userDnsByUsername, $folderIdsByMemberDn): void {
                foreach ($profiles as $profile) {
                    $userDn = filled($profile->username)
                        ? ($userDnsByUsername[mb_strtolower($profile->username)] ?? null)
                        : null;

                    $expected = array_values(array_unique($userDn !== null ? ($folderIdsByMemberDn[$userDn] ?? []) : []));
                    [$suggestedLinks, $grantedLinks] = $profile->folders
                        ->partition(fn (Folder $folder): bool => (bool) $folder->pivot->suggestion);
                    $granted = $grantedLinks->modelKeys();
                    $suggested = $suggestedLinks->modelKeys();

                    $attached = array_diff($expected, $granted, $suggested);
                    $confirmed = array_values(array_intersect($expected, $suggested));
                    $detached = array_diff($granted, $expected);
                    if ($attached === [] && $confirmed === [] && $detached === []) {
                        continue;
                    }

                    $this->log('Profile '.($profile->username ?? '#'.$profile->id)
                        .': +'.count($attached).' -'.count($detached).' suggestions granted '.count($confirmed));
                    $this->profilesChanged++;

                    if ($this->dryRun) {
                        continue;
                    }

                    if ($confirmed !== []) {
                        $profile->folders()->updateExistingPivot($confirmed, ['suggestion' => false]);
                    }

                    $profile->grantedFolders()->sync($expected);
                }
            });
    }
}
