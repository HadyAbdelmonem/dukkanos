<?php

declare(strict_types=1);

namespace App\Shared\Mail;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Proof of a mail delivery attempt (Phase 19, F19.4).
 *
 * `sent` = left the application through a real transport.
 * `not_sent` = no real transport configured (log mailer, or array
 * outside tests); nothing was sent and no screen may claim it was.
 * `failed` = the transport was called and threw; `error` carries
 * the transport's message (truncated, never a credential — the
 * API transport never puts its key in an exception message).
 *
 * @property int $id
 * @property int|null $business_id
 * @property int|null $business_invitation_id
 * @property string $recipient
 * @property string $template
 * @property string $status
 * @property string $transport
 * @property string|null $provider_message_id
 * @property string|null $error
 * @property Carbon|null $sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'business_id', 'business_invitation_id', 'recipient', 'template',
    'status', 'transport', 'provider_message_id', 'error', 'sent_at',
])]
final class MailLog extends Model
{
    public const STATUS_SENT = 'sent';

    public const STATUS_NOT_SENT = 'not_sent';

    public const STATUS_FAILED = 'failed';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }
}
