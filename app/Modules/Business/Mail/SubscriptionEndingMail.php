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
 * Subscription ending (18 Dec 2026): sent three days before the paid
 * period ends. Arabic RTL, the exact end date, and what happens next —
 * read-only, nothing deleted, renew from the console.
 */
final class SubscriptionEndingMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $ownerName,
        public readonly string $shopName,
        public readonly string $endsOn,
        public readonly int $daysLeft,
        public readonly string $planName = '',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                (string) config('mail.from.address', 'noreply@dukkanos.local'),
                (string) trans('app.name'),
            ),
            subject: (string) trans('emails.subscription_ending_subject', [
                'shop' => $this->shopName,
                'days' => (string) $this->daysLeft,
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.subscription-ending',
            text: 'emails.subscription-ending-text',
            with: [
                'ownerName' => $this->ownerName,
                'shopName' => $this->shopName,
                'endsOn' => $this->endsOn,
                'daysLeft' => $this->daysLeft,
                'planName' => $this->planName,
            ],
        );
    }
}
