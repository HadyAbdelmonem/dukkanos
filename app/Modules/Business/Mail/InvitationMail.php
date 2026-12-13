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
 * The invitation email (Phase 19, F19.4): Arabic RTL HTML + text,
 * shop name in the subject and as the sender display name, link
 * under the shop address (/s/<slug>/invitations/<token>), expiry
 * shown dd/mm/yyyy. The raw token lives only in this link.
 */
final class InvitationMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $shopName,
        public readonly string $inviteeEmail,
        public readonly string $roleLabel,
        public readonly string $inviterName,
        public readonly string $acceptUrl,
        public readonly string $expiresOn,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                (string) config('mail.from.address', 'noreply@dukkanos.local'),
                $this->shopName,
            ),
            subject: trans('members.mail_subject', ['shop' => $this->shopName]),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.invitation',
            text: 'emails.invitation-text',
            with: [
                'shopName' => $this->shopName,
                'inviteeEmail' => $this->inviteeEmail,
                'roleLabel' => $this->roleLabel,
                'inviterName' => $this->inviterName,
                'acceptUrl' => $this->acceptUrl,
                'expiresOn' => $this->expiresOn,
            ],
        );
    }
}
