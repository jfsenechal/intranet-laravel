<?php

declare(strict_types=1);

namespace AcMarche\Agent\Console\Commands;

use AcMarche\Agent\Ldap\FolderLdap;
use AcMarche\Agent\Models\Folder;
use Illuminate\Console\Command;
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
    protected $description = 'Sync the shared folders with the groups of Active Directory';

    private int $created = 0;

    private int $updated = 0;

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $branches = $this->readBranches();
        if ($branches === null) {
            return SfCommand::FAILURE;
        }

        $work = function () use ($branches, $dryRun): void {
            $seenGuids = [];

            foreach ($branches as ['branch' => $branch, 'groups' => $groups]) {
                $root = $this->upsert($branch, (string) $branch->getFirstAttribute('ou'), null, $dryRun);
                $seenGuids[] = $root->ldap_guid;

                foreach ($groups as $group) {
                    $folder = $this->upsert($group, (string) $group->getFirstAttribute('cn'), $root->id, $dryRun);
                    $seenGuids[] = $folder->ldap_guid;
                }
            }

            $this->deleteMissing($seenGuids, $dryRun);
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

        return SfCommand::SUCCESS;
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
}
