<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\LoginHistoryRecorder;
use App\Modules\Identity\Services\TwoFactorService;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Confirm 2FA enrollment with a current TOTP code (F2.2).
 *
 * On success the user is confirmed and the 8 recovery codes are
 * returned (plaintext, shown once by the controller). On a wrong,
 * expired, or replayed code — or an already-confirmed enrollment —
 * a validation error is thrown and nothing changes. The confirm and
 * the audit row commit together.
 */
final class ConfirmTwoFactorEnrollmentAction extends Action
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    /** @return array<int, string> the recovery codes, shown once. */
    protected function handle(mixed ...$args): array
    {
        /** @var User $user */
        [$user, $code] = $args;

        $codes = $this->twoFactor->confirmEnrollment($user, $code);

        if ($codes === null) {
            throw ValidationException::withMessages([
                'code' => trans('two_factor.invalid_code'),
            ]);
        }

        // Phase 21: rotate + stamp device history (P21-ADR-02).
        app(LoginHistoryRecorder::class)->twoFactorSatisfied($user);

        AuditLogger::record('auth.two_factor_enabled', $user, [], $user);

        return $codes;
    }
}
