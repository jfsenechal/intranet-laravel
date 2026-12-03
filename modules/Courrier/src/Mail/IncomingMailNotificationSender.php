<?php

declare(strict_types=1);

namespace AcMarche\Courrier\Mail;

use AcMarche\Courrier\Models\IncomingMail;
use AcMarche\Courrier\Models\Recipient;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Delivers an {@see IncomingMailNotification} to one recipient, shared by the
 * daily batch and the notification of a single mail from its view page.
 */
final readonly class IncomingMailNotificationSender
{
    /**
     * @param  Address|null  $sender  The admin who triggered the send; null on a console/scheduled run, the mailable then falls back to the configured default address.
     */
    public function __construct(
        private ?Address $sender = null,
        private ?CarbonInterface $mailDate = null,
        private ?string $note = null,
    ) {}

    /**
     * A recipient who takes their files by mail gets a second chance without
     * them: attachments are what usually breaks delivery (a message over the
     * SMTP size limit, an unreadable file), and the listing alone is worth more
     * than nothing. The retry carries a notice pointing to the application, and
     * only a failure of that plain mail reports the recipient as not reached.
     *
     * @param  Collection<int, IncomingMail>  $incomingMails
     * @return bool Whether the recipient was reached.
     */
    public function notify(Recipient $recipient, Collection $incomingMails): bool
    {
        try {
            $this->send($recipient, $incomingMails, $recipient->receives_attachments);

            return true;
        } catch (Throwable $throwable) {
            Log::error(sprintf(
                'Courrier notification failed for %s: %s',
                $recipient->email,
                $throwable->getMessage(),
            ));
        }

        if (! $recipient->receives_attachments) {
            return false;
        }

        try {
            $this->send($recipient, $incomingMails, false, attachmentsUnavailable: true);

            return true;
        } catch (Throwable $throwable) {
            Log::error(sprintf(
                'Courrier notification without attachments also failed for %s: %s',
                $recipient->email,
                $throwable->getMessage(),
            ));

            return false;
        }
    }

    /**
     * @param  Collection<int, IncomingMail>  $incomingMails
     */
    private function send(
        Recipient $recipient,
        Collection $incomingMails,
        bool $includeAttachments,
        bool $attachmentsUnavailable = false,
    ): void {
        $notification = new IncomingMailNotification(
            $recipient,
            $incomingMails,
            $includeAttachments,
            $this->mailDate,
            $attachmentsUnavailable,
            $this->note,
        );

        $notification->resolvedSender = $this->sender;

        Mail::to(new Address($recipient->email))->send($notification);
    }
}
