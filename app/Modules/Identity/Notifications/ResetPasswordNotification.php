<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use App\Modules\Business\Models\Business;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Password-reset email (Phase 19, F19.4): Arabic, Dukkan
 * branding, shop name in the subject when the reset started at
 * a shop address, link carrying that shop (the URL callback in
 * AppServiceProvider). Sent through the same configured
 * transport as invitations — the HTTPS-API mailer on Render.
 */
final class ResetPasswordNotification extends ResetPassword
{
    public function toMail(mixed $notifiable): MailMessage
    {
        $shopName = $this->shopName();

        return (new MailMessage)
            ->subject($shopName !== null
                ? trans('auth.reset_mail_subject_shop', ['shop' => $shopName])
                : trans('auth.reset_mail_subject'))
            ->greeting(trans('auth.reset_mail_greeting'))
            ->line(trans('auth.reset_mail_line'))
            ->action(trans('auth.reset_mail_button'), $this->resetUrl($notifiable))
            ->line(trans('auth.reset_mail_expiry', [
                'minutes' => (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60),
            ]))
            ->line(trans('auth.reset_mail_ignore'))
            ->salutation(trans('auth.reset_mail_salutation'));
    }

    private function shopName(): ?string
    {
        $slug = session('password_reset_shop_slug');

        if (! is_string($slug) || $slug === '') {
            return null;
        }

        $name = Business::query()->where('subdomain', $slug)->value('name');

        return is_string($name) && $name !== '' ? $name : null;
    }
}
