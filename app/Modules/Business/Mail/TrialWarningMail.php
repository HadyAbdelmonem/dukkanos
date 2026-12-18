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
 * Trial warning (18 Dec 2026): sent 3 days before the trial ends and
 * again on the last day. Arabic RTL, the exact end date, and what
 * happens next — the shop becomes read-only, nothing is deleted.
 */
final class TrialWarningMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $ownerName,
        public readonly string $shopName,
        public readonly string $endsOn,
        public readonly int $daysLeft,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                (string) config('mail.from.address', 'noreply@dukkanos.local'),
                (string) trans('app.name'),
            ),
            subject: (string) trans('emails.trial_warning_subject', [
                'shop' => $this->shopName,
                'days' => (string) $this->daysLeft,
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.trial-warning',
            text: 'emails.trial-warning-text',
            with: [
                'ownerName' => $this->ownerName,
                'shopName' => $this->shopName,
                'endsOn' => $this->endsOn,
                'daysLeft' => $this->daysLeft,
            ],
        );
    }
}
