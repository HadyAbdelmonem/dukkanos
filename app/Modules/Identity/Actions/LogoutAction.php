<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\LoginHistory;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\LoginHistoryRecorder;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\Auth;

/**
 * Log a user out (F2.1).
 *
 * Deliberately NOT a base `Action`: logout is session state + one
 * audit insert — nothing needs a transaction, and an audit failure
 * must never turn a logout into a 500.
 */
final class LogoutAction
{
    public function __invoke(User $user): void
    {
        AuditLogger::record('auth.logout', $user, [], $user);

        // Phase 21 (F21.3): close the device-history row.
        app(LoginHistoryRecorder::class)->close(
            session()->getId(),
            LoginHistory::ENDED_LOGOUT,
        );

        Auth::logout();

        session()->invalidate();
        session()->regenerateToken();
    }
}
