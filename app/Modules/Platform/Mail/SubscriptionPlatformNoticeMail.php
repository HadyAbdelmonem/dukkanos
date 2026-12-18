<?php

declare(strict_types=1);

namespace App\Modules\Platform\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The platform owner's copy of a subscription reminder (18 Dec 2026):
 * which shop, which plan, which owner, and when the period ends. Sent
 * alongside the shop's own email, at the same two moments.
 */
final class SubscriptionPlatformNoticeMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $shopName,
        public readonly string $ownerEmail,
        public readonly string $endsOn,
        public readonly int $daysLeft,
        public readonly string $planName = '',
        public readonly bool $ended = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                (string) config('mail.from.address', 'noreply@dukkanos.local'),
                (string) trans('app.name'),
            ),
            subject: (string) trans('emails.subscription_platform_subject', [
                'shop' => $this->shopName,
                'days' => (string) $this->daysLeft,
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.subscription-platform-notice',
            text: 'emails.subscription-platform-notice-text',
            with: [
                'shopName' => $this->shopName,
                'ownerEmail' => $this->ownerEmail,
                'endsOn' => $this->endsOn,
                'daysLeft' => $this->daysLeft,
                'planName' => $this->planName,
                'ended' => $this->ended,
            ],
        );
    }
}
