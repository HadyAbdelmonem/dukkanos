<?php

declare(strict_types=1);

namespace App\Modules\Business\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Subscription ended (18 Dec 2026): sent on the end date. The shop is
 * read-only from now on: everything stays readable, printable and
 * exportable, and nothing is deleted.
 */
final class SubscriptionEndedMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $ownerName,
        public readonly string $shopName,
        public readonly string $endsOn,
        public readonly string $planName = '',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                (string) config('mail.from.address', 'noreply@dukkanos.local'),
                (string) trans('app.name'),
            ),
            subject: (string) trans('emails.subscription_ended_subject', ['shop' => $this->shopName]),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.subscription-ended',
            text: 'emails.subscription-ended-text',
            with: [
                'ownerName' => $this->ownerName,
                'shopName' => $this->shopName,
                'endsOn' => $this->endsOn,
                'planName' => $this->planName,
            ],
        );
    }
}
