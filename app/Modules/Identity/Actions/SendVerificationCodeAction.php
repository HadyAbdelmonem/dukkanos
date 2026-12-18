<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Mail\VerificationCodeMail;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Mails a fresh 6-digit sign-up code (18 Dec 2026).
 *
 * Only the hash is stored, so the code cannot be read back out of the
 * database; the expiry is short because a code that lives for hours is
 * a password that never changes. A send failure is logged and
 * reported to the caller — the user is told to try again rather than
 * being left waiting for a mail that never left.
 */
final class SendVerificationCodeAction
{
    public const TTL_MINUTES = 30;

    /** @return bool whether the mail left the application */
    public function __invoke(User $user): bool
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $user->forceFill([
            'email_verification_code' => Hash::make($code),
            'email_verification_expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'email_verification_sent_at' => now(),
        ])->save();

        try {
            Mail::to($user->email)->send(new VerificationCodeMail(
                (string) $user->name,
                $code,
                (string) self::TTL_MINUTES,
            ));

            return true;
        } catch (\Throwable $e) {
            Log::warning('Verification code mail failed.', [
                'user_id' => $user->getKey(),
                'error' => mb_substr($e->getMessage(), 0, 500),
            ]);

            return false;
        }
    }
}
