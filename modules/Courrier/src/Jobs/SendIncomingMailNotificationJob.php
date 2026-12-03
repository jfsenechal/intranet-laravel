<?php

declare(strict_types=1);

namespace AcMarche\Courrier\Jobs;

use AcMarche\Courrier\Enums\DepartmentCourrierEnum;
use AcMarche\Courrier\Mail\IncomingMailNotificationSender;
use AcMarche\Courrier\Models\IncomingMail;
use AcMarche\Courrier\Models\Recipient;
use AcMarche\Courrier\Repository\IncomingMailRepository;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class SendIncomingMailNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public function __construct(
        public readonly CarbonInterface $mailDate,
        public readonly bool $force = false,
        public readonly ?Address $sender = null,
        public readonly ?DepartmentCourrierEnum $department = null,
    ) {}

    public function handle(): void
    {
        if ($this->force) {
            IncomingMail::query()
                ->whereDate('mail_date', $this->mailDate)
                ->when(
                    $this->department instanceof DepartmentCourrierEnum,
                    fn (Builder $query): Builder => $query->where('department', $this->department->value),
                )
                ->update(['is_notified' => false]);
        }

        $repository = new IncomingMailRepository();
        $notificationSender = new IncomingMailNotificationSender($this->sender, $this->mailDate);

        $recipients = Recipient::query()
            ->whereNotNull('email')
            ->get();

        // Mail is marked as notified only after the whole loop completes, using
        // the ids of successfully delivered mail. Marking inside the loop would
        // flip is_notified before later recipients are evaluated and starve every
        // recipient of the same mail after the first one (they query is_notified
        // = false and find nothing).
        $notifiedMailIds = [];

        foreach ($recipients as $recipient) {
            $incomingMails = $repository->getIncomingMailsForRecipient($recipient, $this->mailDate, false, $this->department);

            if ($incomingMails->isEmpty()) {
                continue;
            }

            if (! $notificationSender->notify($recipient, $incomingMails)) {
                continue;
            }

            $notifiedMailIds = [...$notifiedMailIds, ...$incomingMails->pluck('id')->all()];
        }

        if ($notifiedMailIds !== []) {
            IncomingMail::query()
                ->whereIn('id', array_unique($notifiedMailIds))
                ->update(['is_notified' => true]);
        }
    }
}
