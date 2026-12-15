<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use App\Shared\Mail\MailDelivery;
use App\Shared\Mail\MailLog;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Send a password-reset link (F2.1 + Phase 19 F19.4).
 *
 * The reply to the user is always the same generic message, so
 * the existence of an account cannot be probed — including when
 * mail is broken. Internally the attempt is honest: with no real
 * transport configured (MAIL_MAILER=log) nothing is sent, no
 * token is created, and mail_logs + audit record `not_sent`; a
 * transport failure records `failed` instead of surfacing as a
 * 500 that would leak that the account exists.
 */
final class RequestPasswordResetAction extends Action
{
    protected function handle(mixed ...$args): string
    {
        /** @var string $email */
        [$email] = $args;
        $email = Str::lower(trim($email));

        /** @var User|null $user */
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            return Password::INVALID_USER;
        }

        $mail = app(MailDelivery::class);
        $reason = $mail->notSentReason();

        if ($reason !== null) {
            $mail->recordAttempt(
                MailDelivery::TEMPLATE_PASSWORD_RESET,
                $email,
                MailLog::STATUS_NOT_SENT,
                $reason,
            );

            AuditLogger::record('auth.password_reset_not_sent', $user, [
                'reason' => ['old' => null, 'new' => 'transport_not_configured'],
                'transport' => ['old' => null, 'new' => $mail->transportLabel()],
            ], $user);

            Log::warning('Password-reset email not sent: no real mail transport.', [
                'transport' => $mail->transportLabel(),
            ]);

            return Password::RESET_LINK_SENT;
        }

        try {
            $status = Password::sendResetLink(['email' => $email]);
        } catch (\Throwable $e) {
            $mail->recordAttempt(
                MailDelivery::TEMPLATE_PASSWORD_RESET,
                $email,
                MailLog::STATUS_FAILED,
                $e->getMessage(),
            );

            AuditLogger::record('auth.password_reset_not_sent', $user, [
                'reason' => ['old' => null, 'new' => 'transport_failed'],
                'transport' => ['old' => null, 'new' => $mail->transportLabel()],
            ], $user);

            Log::warning('Password-reset email failed.', [
                'transport' => $mail->transportLabel(),
                'error' => mb_substr($e->getMessage(), 0, 500),
            ]);

            return Password::RESET_LINK_SENT;
        }

        if ($status === Password::RESET_LINK_SENT) {
            $mail->recordAttempt(
                MailDelivery::TEMPLATE_PASSWORD_RESET,
                $email,
                MailLog::STATUS_SENT,
            );

            AuditLogger::record('auth.password_reset_requested', $user, [], $user);
        }

        return $status;
    }
}
