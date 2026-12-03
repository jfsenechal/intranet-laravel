<?php

declare(strict_types=1);

namespace AcMarche\Courrier\Jobs;

use AcMarche\Courrier\Mail\IncomingMailNotificationSender;
use AcMarche\Courrier\Models\IncomingMail;
use AcMarche\Courrier\Repository\DepartmentScope;
use AcMarche\Courrier\Repository\RecipientRepository;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Notify the recipients of one mail, whether or not it was notified before.
 *
 * Started from the view page of the mail, typically after its recipients were
 * changed: the daily batch skips a mail already notified, so a recipient added
 * afterwards would otherwise never hear of it. Only the recipients the mail is
 * addressed to are notified, not the index-role readers the batch includes.
 */
final class NotifyIncomingMailJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 300;

    public function __construct(
        public readonly int $incomingMailId,
        public readonly ?string $note = null,
        public readonly ?Address $sender = null,
    ) {}

    public function handle(): void
    {
        $incomingMail = IncomingMail::query()
            ->withoutGlobalScope(DepartmentScope::class)
            ->with(['services', 'recipients', 'attachments', 'category'])
            ->find($this->incomingMailId);

        if ($incomingMail === null || $incomingMail->is_draft) {
            return;
        }

        $notificationSender = new IncomingMailNotificationSender($this->sender, $incomingMail->mail_date, $this->note);
        $isNotified = false;

        foreach (RecipientRepository::addressedBy($incomingMail) as $recipient) {
            if ($notificationSender->notify($recipient, collect([$incomingMail]))) {
                $isNotified = true;
            }
        }

        if ($isNotified && ! $incomingMail->is_notified) {
            // A query update, like the daily batch: the flag alone does not
            // warrant re-indexing the mail.
            IncomingMail::query()->withoutGlobalScope(DepartmentScope::class)->whereKey($incomingMail->id)->update(['is_notified' => true]);
        }
    }
}
