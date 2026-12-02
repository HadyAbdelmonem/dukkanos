<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Closes an accounting period (F4.3): a closed
 * period refuses postings (enforced by F4.4).
 * Closing an already-closed period is refused.
 */
final class CloseAccountingPeriodAction extends Action
{
    protected function handle(mixed ...$args): AccountingPeriod
    {
        /** @var AccountingPeriod $period */
        /** @var User $actor */
        [$period, $actor] = $args;

        if (! $period->isOpen()) {
            throw ValidationException::withMessages([
                'status' => trans('accounting.period_already_closed'),
            ]);
        }

        $period->update(['status' => AccountingPeriod::STATUS_CLOSED]);

        AuditLogger::record('accounting.period_closed', $period, [
            'fiscal_year' => $period->fiscal_year,
            'period_start' => $period->period_start->toDateString(),
        ], $actor, $period->business_id);

        return $period->refresh();
    }
}
