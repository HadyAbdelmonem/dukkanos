<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountingPeriodResolver;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\DayCloseService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Closes a fiscal year (F11.2, E11.6): posts ONE
 * balanced journal that zeroes every revenue and
 * expense account and moves the cumulative net
 * income to retained earnings (3400), then closes
 * the year's last period. The first eleven months
 * must already be closed and the last one open —
 * the closing entry is dated the last day of the
 * year, and the engine refuses postings into a
 * closed period, so a hand-closed December must
 * be reopened (with reason) first.
 *
 * Idempotent (D3): a second run finds the
 * existing closing journal and refuses — the
 * `journal_entries_source_unique` index plus
 * PostingService idempotency is the backstop.
 * The entry is dated when it is RUN (D9): its
 * created_at is the posting time, like every
 * other journal; only its period_id is the
 * fiscal year's last period.
 */
final class CloseFiscalYearAction extends Action
{
    protected function handle(mixed ...$args): JournalEntry
    {
        /** @var Business $business */
        /** @var AccountingPeriod $lastPeriod */
        /** @var User $actor */
        [$business, $lastPeriod, $actor] = $args;
        $businessId = $business->getKey();

        $periods = AccountingPeriod::query()
            ->where('business_id', $businessId)
            ->where('fiscal_year', $lastPeriod->fiscal_year)
            ->orderBy('period_start')
            ->get();

        if ($periods->count() !== 12) {
            throw ValidationException::withMessages([
                'fiscal_year' => trans('accounting.year_end_incomplete_year'),
            ]);
        }

        /** @var AccountingPeriod $last */
        $last = $periods->last();

        if ($last->getKey() !== $lastPeriod->getKey()) {
            throw ValidationException::withMessages([
                'period' => trans('accounting.year_end_period_not_last'),
            ]);
        }

        foreach ($periods->slice(0, 11) as $period) {
            if ($period->isOpen()) {
                throw ValidationException::withMessages([
                    'fiscal_year' => trans('accounting.year_end_earlier_period_open'),
                ]);
            }
        }

        if (! $last->isOpen()) {
            throw ValidationException::withMessages([
                'period' => trans('accounting.year_end_last_period_closed'),
            ]);
        }

        $existing = JournalEntry::query()
            ->where('business_id', $businessId)
            ->where('source_type', 'year_end_closing')
            ->where('source_id', $last->getKey())
            ->first();

        if ($existing !== null) {
            throw ValidationException::withMessages([
                'fiscal_year' => trans('accounting.year_end_already_closed'),
            ]);
        }

        // Cumulative P&L nets: all posted lines up
        // to the end of the last local day (no lower
        // bound — a year that was never closed still
        // closes its full cumulative balance). The
        // end is the next local midnight in UTC, so
        // a DST day cannot leak a slice of the
        // neighbouring day (F10.3 rule).
        [, $end] = app(DayCloseService::class)->dayBounds(
            $business, $last->period_end->toDateString(),
        );

        /** @var array<int, array{debit: BigDecimal, credit: BigDecimal}> $sums */
        $sums = [];
        $lines = JournalEntryLine::query()
            ->whereHas('entry', fn ($query) => $query
                ->where('business_id', $businessId)
                ->where('status', JournalEntry::STATUS_POSTED)
                ->where('created_at', '<', $end))
            ->whereHas('account', fn ($query) => $query
                ->whereIn('account_type', [ChartOfAccount::TYPE_REVENUE, ChartOfAccount::TYPE_EXPENSE]))
            ->get(['gl_account_id', 'base_debit', 'base_credit']);

        foreach ($lines as $line) {
            $id = (int) $line->gl_account_id;
            $sums[$id] ??= ['debit' => BigDecimal::zero(), 'credit' => BigDecimal::zero()];
            $sums[$id]['debit'] = $sums[$id]['debit']->plus(BigDecimal::of((string) $line->base_debit));
            $sums[$id]['credit'] = $sums[$id]['credit']->plus(BigDecimal::of((string) $line->base_credit));
        }

        // Type-signed net per account (F11.1 D9):
        // revenue is credit-positive, expenses are
        // debit-positive. A zero net needs no line.
        /** @var array<int, array{account: ChartOfAccount, net: BigDecimal}> $closings */
        $closings = [];
        $netIncome = BigDecimal::zero();

        foreach ($sums as $accountId => $sum) {
            /** @var ChartOfAccount|null $account */
            $account = ChartOfAccount::query()
                ->where('business_id', $businessId)
                ->find($accountId);

            if ($account === null) {
                continue;
            }

            $net = $account->account_type === ChartOfAccount::TYPE_REVENUE
                ? $sum['credit']->minus($sum['debit'])
                : $sum['debit']->minus($sum['credit']);

            if ($net->isZero()) {
                continue;
            }

            $closings[] = ['account' => $account, 'net' => $net];
            $netIncome = $account->account_type === ChartOfAccount::TYPE_REVENUE
                ? $netIncome->plus($net)
                : $netIncome->minus($net);
        }

        if ($closings === []) {
            throw ValidationException::withMessages([
                'fiscal_year' => trans('accounting.year_end_nothing_to_close'),
            ]);
        }

        // Retained earnings is needed only when
        // the year actually made or lost money.
        $retained = null;
        if (! $netIncome->isZero()) {
            $retained = AccountMappingResolver::accountFor($business, 'retained_earnings');

            if ($retained === null) {
                throw ValidationException::withMessages([
                    'fiscal_year' => trans('accounting.year_end_no_retained_earnings'),
                ]);
            }
        }

        // Each line zeroes its account: a revenue
        // credit balance is debited away, an expense
        // debit balance is credited away (a negative
        // net flips the side). The retained line
        // takes the difference, so the entry balances
        // by construction.
        /** @var array<int, array{gl_account_id: int, debit: string, credit: string}> $entryLines */
        $entryLines = [];

        foreach ($closings as ['account' => $account, 'net' => $net]) {
            $amount = (string) $net->abs()->toScale(4);

            if ($account->account_type === ChartOfAccount::TYPE_REVENUE) {
                $entryLines[] = $net->isPositive()
                    ? ['gl_account_id' => (int) $account->getKey(), 'debit' => $amount, 'credit' => '0.0000']
                    : ['gl_account_id' => (int) $account->getKey(), 'debit' => '0.0000', 'credit' => $amount];
            } else {
                $entryLines[] = $net->isPositive()
                    ? ['gl_account_id' => (int) $account->getKey(), 'debit' => '0.0000', 'credit' => $amount]
                    : ['gl_account_id' => (int) $account->getKey(), 'debit' => $amount, 'credit' => '0.0000'];
            }
        }

        if ($retained !== null) {
            $amount = (string) $netIncome->abs()->toScale(4);
            $entryLines[] = $netIncome->isPositive()
                ? ['gl_account_id' => (int) $retained->getKey(), 'debit' => '0.0000', 'credit' => $amount]
                : ['gl_account_id' => (int) $retained->getKey(), 'debit' => $amount, 'credit' => '0.0000'];
        }

        [$number] = app(DocumentNumberService::class)->nextRaw(
            (int) $businessId, null, 'year_end_closing', 'YEC-', 4,
        );
        $documentNumber = 'YEC-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);

        // The entry's period is the last period of
        // the year: its local date is the period-end
        // date (midnight in the business timezone).
        $at = CarbonImmutable::parse(
            $last->period_end->toDateString(),
            AccountingPeriodResolver::timezone($business),
        )->setTimezone('UTC');

        $entry = app(PostingService::class)->post(
            $business,
            'year_end_closing',
            (int) $last->getKey(),
            $documentNumber,
            (string) $business->base_currency,
            '1',
            $at,
            $entryLines,
            null,
            $actor,
        );

        // Close the last period inside the same
        // transaction (nested actions share it): a
        // failure anywhere posts nothing and closes
        // nothing.
        app(CloseAccountingPeriodAction::class)($last, $actor);

        AuditLogger::record('accounting.year_end_closed', $entry, [
            'fiscal_year' => $last->fiscal_year,
            'document_number' => $documentNumber,
            'net_income' => (string) $netIncome->toScale(4),
        ], $actor, (int) $businessId);

        return $entry->refresh();
    }
}
