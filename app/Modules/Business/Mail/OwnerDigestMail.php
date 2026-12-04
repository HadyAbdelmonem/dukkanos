<?php

declare(strict_types=1);

namespace App\Modules\Business\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The owner digest email (F10.7, E10.8) — the first
 * Mailable in the app. HTML (AR, RTL) + plain-text
 * parts; the numbers come from the frozen payload
 * snapshot, never re-queried.
 */
final class OwnerDigestMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $mailSubject,
        public readonly array $payload,
        public readonly string $whatsappText,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.digest',
            text: 'emails.digest-text',
            with: [
                'subject' => $this->mailSubject,
                'payload' => $this->payload,
                'whatsappText' => $this->whatsappText,
            ],
        );
    }
}
