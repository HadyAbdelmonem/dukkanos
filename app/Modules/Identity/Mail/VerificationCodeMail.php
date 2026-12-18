<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The sign-up verification code (18 Dec 2026): Arabic RTL HTML plus a
 * text part, the 6-digit code shown big and in Latin digits, and the
 * expiry in plain words. Nothing else is in the mail — no password,
 * no link that logs anyone in.
 */
final class VerificationCodeMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $code,
        public readonly string $expiresInMinutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                (string) config('mail.from.address', 'noreply@dukkanos.local'),
                (string) trans('app.name'),
            ),
            subject: (string) trans('emails.verification_subject', ['code' => $this->code]),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.verification-code',
            text: 'emails.verification-code-text',
            with: [
                'recipientName' => $this->recipientName,
                'code' => $this->code,
                'expiresInMinutes' => $this->expiresInMinutes,
            ],
        );
    }
}
