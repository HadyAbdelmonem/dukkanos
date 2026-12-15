<?php

declare(strict_types=1);

namespace App\Shared\Mail;

use App\Modules\Business\Mail\InvitationMail;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Platform\Support\ShopAddress;
use App\Shared\Dates\DisplayDate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Honest mail delivery (Phase 19, F19.4, P19-ADR-02, §0.2/§4.3.10).
 *
 * Every invitation/resend attempt ends in exactly one mail_logs
 * row: `sent` (left through a real transport), `failed` (the
 * transport threw — error recorded), or `not_sent` (no real
 * transport is configured, so nothing was even attempted: the
 * `log` mailer writes to a file, and `array` outside the test
 * environment only captures in memory). Callers flash "sent" only
 * for the first; the other two surface as "not sent" with a
 * resend path. The raw invitation token is never logged.
 */
final class MailDelivery
{
    public const TEMPLATE_INVITATION = 'invitation';

    public const TEMPLATE_PASSWORD_RESET = 'password_reset';

    /** The configured mailer name, e.g. `dukkan-api`, `smtp`, `log`. */
    public function mailer(): string
    {
        return (string) config('mail.default', 'log');
    }

    /** Transport label recorded in mail_logs. */
    public function transportLabel(): string
    {
        return $this->mailer() === 'dukkan-api'
            ? 'dukkan-api-'.(string) config('services.mail_api.provider', 'resend')
            : $this->mailer();
    }

    /**
     * Why mail cannot leave the application right now, or null
     * when a real transport is configured. `array` counts as a
     * capture transport only under tests (phpunit.xml), where
     * "sent" means captured by the test harness.
     */
    public function notSentReason(): ?string
    {
        return match ($this->mailer()) {
            'log' => 'MAIL_MAILER=log writes mail to a log file; nothing is sent.',
            'array' => app()->environment('testing')
                ? null
                : 'MAIL_MAILER=array only captures mail in memory; nothing is sent.',
            'dukkan-api' => $this->apiNotSentReason(),
            default => null,
        };
    }

    public function isDeliverable(): bool
    {
        return $this->notSentReason() === null;
    }

    /**
     * Send (or honestly not-send) one invitation email and log it.
     * Never throws for a transport failure: the returned row says
     * what happened and the caller reports it.
     */
    public function sendInvitation(BusinessInvitation $invitation, string $rawToken): MailLog
    {
        $invitation->loadMissing(['business', 'role', 'inviter']);
        $business = $invitation->business;

        $reason = $this->notSentReason();

        if ($reason !== null) {
            $log = $this->record(
                self::TEMPLATE_INVITATION,
                $invitation->email,
                MailLog::STATUS_NOT_SENT,
                $reason,
                $invitation,
            );

            Log::warning('Invitation email not sent: no real mail transport.', [
                'invitation_id' => $invitation->getKey(),
                'business_id' => $invitation->business_id,
                'transport' => $this->transportLabel(),
            ]);

            return $log;
        }

        $address = $business !== null ? ShopAddress::pathFor($business) : null;
        $acceptUrl = url(($address ?? '').'/invitations/'.$rawToken);

        try {
            $sent = Mail::to($invitation->email)->send(new InvitationMail(
                shopName: $business !== null ? $business->name : 'Dukkan',
                inviteeEmail: $invitation->email,
                roleLabel: $this->roleLabel($invitation),
                inviterName: $invitation->inviter->name ?? 'Dukkan',
                acceptUrl: $acceptUrl,
                expiresOn: DisplayDate::date($invitation->expires_at) ?? '',
            ));
        } catch (\Throwable $e) {
            $log = $this->record(
                self::TEMPLATE_INVITATION,
                $invitation->email,
                MailLog::STATUS_FAILED,
                mb_substr($e->getMessage(), 0, 1000),
                $invitation,
            );

            Log::warning('Invitation email failed.', [
                'invitation_id' => $invitation->getKey(),
                'business_id' => $invitation->business_id,
                'transport' => $this->transportLabel(),
                'error' => mb_substr($e->getMessage(), 0, 500),
            ]);

            return $log;
        }

        $invitation->forceFill([
            'last_sent_at' => now(),
            'send_count' => $invitation->send_count + 1,
        ])->save();

        return $this->record(
            self::TEMPLATE_INVITATION,
            $invitation->email,
            MailLog::STATUS_SENT,
            null,
            $invitation,
            // Illuminate's SentMessage forwards getMessageId()
            // through __call, so method_exists() would miss it.
            $sent !== null ? $sent->getMessageId() : null,
        );
    }

    /** Record a non-invitation attempt (password reset) honestly. */
    public function recordAttempt(
        string $template,
        string $recipient,
        string $status,
        ?string $error = null,
        ?int $businessId = null,
    ): MailLog {
        return MailLog::create([
            'business_id' => $businessId,
            'business_invitation_id' => null,
            'recipient' => $recipient,
            'template' => $template,
            'status' => $status,
            'transport' => $this->transportLabel(),
            'provider_message_id' => null,
            'error' => $error !== null ? mb_substr($error, 0, 1000) : null,
            'sent_at' => $status === MailLog::STATUS_SENT ? now() : null,
        ]);
    }

    private function record(
        string $template,
        string $recipient,
        string $status,
        ?string $error,
        BusinessInvitation $invitation,
        ?string $providerMessageId = null,
    ): MailLog {
        return MailLog::create([
            'business_id' => $invitation->business_id,
            'business_invitation_id' => $invitation->getKey(),
            'recipient' => $recipient,
            'template' => $template,
            'status' => $status,
            'transport' => $this->transportLabel(),
            'provider_message_id' => $providerMessageId !== null && $providerMessageId !== ''
                ? mb_substr($providerMessageId, 0, 255)
                : null,
            'error' => $error,
            'sent_at' => $status === MailLog::STATUS_SENT ? now() : null,
        ]);
    }

    private function apiNotSentReason(): ?string
    {
        $provider = (string) config('services.mail_api.provider', 'resend');

        if (! in_array($provider, ['resend', 'postmark'], true)) {
            return "MAIL_API_PROVIDER [{$provider}] is not supported (resend or postmark); nothing is sent.";
        }

        $key = config('services.mail_api.key');

        if (! is_string($key) || trim($key) === '') {
            return 'MAIL_API_KEY is not configured; nothing is sent.';
        }

        return null;
    }

    private function roleLabel(BusinessInvitation $invitation): string
    {
        $role = $invitation->role;

        if ($role === null) {
            return '';
        }

        if ($role->template !== RoleTemplates::TEMPLATE_CUSTOM) {
            $label = trans('platform.role_'.$role->template);

            if ($label !== 'platform.role_'.$role->template) {
                return $label;
            }
        }

        return $role->name;
    }
}
