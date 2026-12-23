<?php

declare(strict_types=1);

namespace AcMarche\Agent\Console\Commands;

use AcMarche\Agent\Ldap\FolderSynchronizer;
use Illuminate\Console\Command;
use Override;
use Symfony\Component\Console\Command\Command as SfCommand;

/**
 * See FolderSynchronizer for what is synced.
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

    public function handle(FolderSynchronizer $synchronizer): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $result = $synchronizer->sync($dryRun, fn (string $line) => $this->line($line));

        foreach ($result->summary() as $line) {
            $result->succeeded()
                ? $this->info(($dryRun ? '[dry-run] ' : '').$line)
                : $this->error($line);
        }

        return $result->succeeded() ? SfCommand::SUCCESS : SfCommand::FAILURE;
    }
}
