<?php

declare(strict_types=1);

namespace AcMarche\Hrm\Mail;

use App\Mail\Concerns\ResolvesSenderAddress;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A free message written by HR to an agent, sent from the connected user's address.
 */
final class EmployeeMessageMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use ResolvesSenderAddress;
    use SerializesModels;

    public ?string $logo = null;

    /**
     * @param  array<int, string>  $attachmentPaths  Paths on the local disk.
     */
    public function __construct(
        public readonly string $messageSubject,
        public readonly string $content,
        public readonly array $attachmentPaths = [],
    ) {
        $this->captureSenderAddress();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: $this->senderAddress(),
            subject: $this->messageSubject,
        );
    }

    public function content(): Content
    {
        $this->logo = public_path('images/Marche_logo.png');
        if (! file_exists($this->logo)) {
            $this->logo = null;
        }

        return new Content(
            view: 'hrm::mail.employee-message',
            with: [
                'title' => $this->messageSubject,
                'content' => $this->content,
                'logo' => $this->logo,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return array_map(
            fn (string $path): Attachment => Attachment::fromStorageDisk('local', $path),
            $this->attachmentPaths,
        );
    }
}
