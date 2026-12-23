<?php

declare(strict_types=1);

namespace AcMarche\Agent\Console\Commands;

use AcMarche\Agent\Ldap\MailboxSynchronizer;
use Illuminate\Console\Command;
use Override;
use Symfony\Component\Console\Command\Command as SfCommand;

/**
 * See MailboxSynchronizer for what is synced.
 */
final class SyncMailboxesCommand extends Command
{
    /**
     * @var string
     */
    #[Override]
    protected $signature = 'agent:sync-mailboxes {--dry-run : Show what would change without writing}';

    /**
     * @var string
     */
    #[Override]
    protected $description = 'Sync the shared mailboxes, and the mailboxes of each profile, with the mail lists of Active Directory';

    public function handle(MailboxSynchronizer $synchronizer): int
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
