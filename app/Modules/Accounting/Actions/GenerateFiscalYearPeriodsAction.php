<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Generates the 12 monthly periods of one fiscal
 * year (F4.3). The fiscal year starts on the
 * business settings' `fiscal_year_start` (MM-DD).
 * Idempotent: months that already exist are
 * skipped. A month that overlaps an existing
 * period (a different fiscal year already covers
 * it) refuses the whole generation — nothing is
 * created partially.
 */
final class GenerateFiscalYearPeriodsAction extends Action
{
    /** @return list<AccountingPeriod> */
    protected function handle(mixed ...$args): array
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $fiscalYear, $actor] = $args;
        $businessId = $business->getKey();

        // The fiscal year starts on the business
        // settings' `fiscal_year_start` (MM-DD,
        // default "01-01"): year 2026 with a July
        // start begins 2026-07-01.
        /** @var BusinessSettings|null $settings */
        $settings = BusinessSettings::query()
            ->where('business_id', $businessId)
            ->first();
        $monthDay = $settings !== null ? $settings->fiscal_year_start : '01-01';

        $start = CarbonImmutable::createFromFormat('Y-m-d', $fiscalYear.'-'.$monthDay)
            ->setTimezone('UTC');

        // The fiscal-year label: the start year
        // when the year starts on 01-01, else
        // "YYYY-YYYY+1".
        $startYear = (int) $start->format('Y');
        $label = $start->format('m-d') === '01-01'
            ? (string) $startYear
            : $startYear.'-'.($startYear + 1);

        $months = [];
        for ($i = 0; $i < 12; $i++) {
            $monthStart = $start->addMonthsNoOverflow($i)->startOfMonth();
            $monthEnd = $monthStart->endOfMonth();
            $months[] = [$monthStart, $monthEnd];
        }

        // Months that already exist under THIS
        // fiscal-year label are skipped — that is
        // the idempotency. A month that exists under
        // a DIFFERENT label is not skipped: it goes
        // through the overlap check below, which
        // refuses it, because one physical month
        // cannot belong to two fiscal years.
        $missing = [];
        foreach ($months as [$monthStart, $monthEnd]) {
            $exists = AccountingPeriod::query()
                ->where('business_id', $businessId)
                ->where('fiscal_year', $label)
                ->whereDate('period_start', $monthStart->toDateString())
                ->exists();

            if (! $exists) {
                $missing[] = [$monthStart, $monthEnd];
            }
        }

        // Refuse the whole generation if any missing
        // month overlaps an existing period (a
        // different fiscal year already covers it).
        foreach ($missing as [$monthStart, $monthEnd]) {
            $overlap = AccountingPeriod::query()
                ->where('business_id', $businessId)
                ->whereDate('period_start', '<=', $monthEnd->toDateString())
                ->whereDate('period_end', '>=', $monthStart->toDateString())
                ->exists();

            if ($overlap) {
                throw ValidationException::withMessages([
                    'fiscal_year' => trans('accounting.period_overlap'),
                ]);
            }
        }

        $created = [];
        foreach ($missing as [$monthStart, $monthEnd]) {

            $created[] = AccountingPeriod::create([
                'business_id' => $businessId,
                'fiscal_year' => $label,
                'period_start' => $monthStart->toDateString(),
                'period_end' => $monthEnd->toDateString(),
                'status' => AccountingPeriod::STATUS_OPEN,
            ]);
        }

        if ($created !== []) {
            AuditLogger::record('accounting.periods_generated', $business, [
                'fiscal_year' => $label,
                'created' => count($created),
            ], $actor, $businessId);
        }

        return $created;
    }
}
