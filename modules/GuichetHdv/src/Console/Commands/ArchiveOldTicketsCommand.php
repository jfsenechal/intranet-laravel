<?php

declare(strict_types=1);

namespace AcMarche\GuichetHdv\Console\Commands;

use AcMarche\GuichetHdv\Models\Ticket;
use Illuminate\Console\Command;
use Override;
use Symfony\Component\Console\Command\Command as SfCommand;

final class ArchiveOldTicketsCommand extends Command
{
    /**
     * @var string
     */
    #[Override]
    protected $signature = 'guichet-hdv:archive-old-tickets';

    /**
     * @var string
     */
    #[Override]
    protected $description = 'Archive tickets created more than 3 days ago';

    public function handle(): int
    {
        $archived = Ticket::query()
            ->where('archive', false)
            ->where('createdAt', '<', now()->subDays(3))
            ->update(['archive' => true]);

        $this->info("Archived {$archived} old ticket(s).");

        return SfCommand::SUCCESS;
    }
}
