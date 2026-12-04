<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Reopens a closed accounting period (F4.3, reason
 * added by F11.2/E11.6): an explicit, audited act —
 * otherwise a mistaken close would be unrecoverable
 * before the F9 period close adds its final lock.
 * Reopening never rewrites history; it only allows
 * new postings. Reopening an open period is refused.
 * The reason is mandatory and stored in the audit
 * row, so a reopen is always explainable.
 */
final class ReopenAccountingPeriodAction extends Action
{
    protected function handle(mixed ...$args): AccountingPeriod
    {
        /** @var AccountingPeriod $period */
        /** @var User $actor */
        [$period, $reason, $actor] = $args;

        if ($period->isOpen()) {
            throw ValidationException::withMessages([
                'status' => trans('accounting.period_already_open'),
            ]);
        }

        $period->update(['status' => AccountingPeriod::STATUS_OPEN]);

        AuditLogger::record('accounting.period_reopened', $period, [
            'fiscal_year' => $period->fiscal_year,
            'period_start' => $period->period_start->toDateString(),
            'reason' => $reason,
        ], $actor, $period->business_id);

        return $period->refresh();
    }
}
