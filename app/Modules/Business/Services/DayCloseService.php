<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\DayClose;
use App\Modules\Business\Models\DayCloseLine;
use App\Modules\Business\Support\DayCloseCategory;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The end-of-day close (F9.8, E9.13/E9.14): per-account, per-category
 * summaries of one Africa/Cairo calendar day, frozen as a snapshot,
 * plus the day-lock that refuses backdated postings.
 *
 * The close posts NOTHING (D1): a variance is reported and explained,
 * never auto-adjusted — cash variances belong to F9.2 sessions.
 * A business day is a Cairo calendar day (D3): movements are bounded
 * by a UTC range derived from the Cairo day, never by a SQL date
 * function. Opening is the account opening balance plus every
 * movement before the day (status posted or reversed — the same
 * rule as CashAccountMovement::balanceFor).
 */
final class DayCloseService
{
    /**
     * The UTC bounds of one Cairo calendar day.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} [start, end)
     */
    public function dayBounds(Business $business, string $date): array
    {
        $tz = $business->timezone ?: 'Africa/Cairo';
        $start = CarbonImmutable::parse($date, $tz)->startOfDay()->setTimezone('UTC');
        // The end is the NEXT day's start-of-day computed in the
        // local timezone first — never start + 24h in UTC. On a DST
        // transition day the next Cairo midnight is 23h (spring
        // forward) or 25h (autumn back) later, and start + 24h
        // would leak a slice of the neighbouring Cairo day
        // (F10.3, E10.3). On every other day this is identical.
        $end = CarbonImmutable::parse($date, $tz)->addDay()->startOfDay()->setTimezone('UTC');

        return [$start, $end];
    }

    /**
     * The pure computation: per account with a non-zero opening or
     * any movement that day — opening, per-category signed totals,
     * expected close. No writes.
     *
     * @return array<int, array{account: CashAccount, opening: string, categories: array<string, string>, expected: string}>
     */
    public function compute(Business $business, string $date): array
    {
        [$start, $end] = $this->dayBounds($business, $date);

        /** @var list<CashAccount> $accounts */
        $accounts = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->orderBy('id')
            ->get()
            ->all();

        $result = [];

        /** @var array<int, array{total: BigDecimal, parts: array<string, BigDecimal>}|null> $paymentCache */
        $paymentCache = [];

        foreach ($accounts as $account) {
            $accountId = (int) $account->getKey();

            $opening = BigDecimal::of((string) $account->opening_balance)
                ->plus(BigDecimal::of($this->movementSum($accountId, null, $start)))
                ->toScale(4, RoundingMode::HalfUp);

            /** @var list<CashAccountMovement> $movements */
            $movements = CashAccountMovement::query()
                ->where('cash_account_id', $accountId)
                ->whereIn('posting_status', [CashAccountMovement::STATUS_POSTED, CashAccountMovement::STATUS_REVERSED])
                ->where('transaction_at', '>=', $start)
                ->where('transaction_at', '<', $end)
                ->orderBy('id')
                ->get()
                ->all();

            /** @var array<string, BigDecimal> $categories */
            $categories = [];

            foreach ($movements as $movement) {
                if ($movement->movement_type === 'opening_balance') {
                    continue;
                }

                $signed = BigDecimal::of((string) $movement->signed_amount);

                if ($movement->movement_type === 'customer_collection') {
                    // The sales-receipts / collections split is by
                    // allocation date (D4), not by type.
                    $parts = $this->collectionParts($movement, $business, $date, $paymentCache);
                } else {
                    $parts = [DayCloseCategory::forMovementType((string) $movement->movement_type) => $signed];
                }

                foreach ($parts as $category => $partAmount) {
                    $categories[$category] ??= BigDecimal::zero();
                    $categories[$category] = $categories[$category]->plus($partAmount);
                }
            }

            $categoryStrings = [];
            $expected = $opening;

            foreach ($categories as $category => $total) {
                $scaled = $total->toScale(4, RoundingMode::HalfUp);
                $categoryStrings[$category] = $scaled->__toString();
                $expected = $expected->plus($scaled);
            }

            $expected = $expected->toScale(4, RoundingMode::HalfUp);

            if ($opening->isZero() && $movements === []) {
                continue;
            }

            $result[$accountId] = [
                'account' => $account,
                'opening' => $opening->__toString(),
                'categories' => $categoryStrings,
                'expected' => $expected->__toString(),
            ];
        }

        return $result;
    }

    /**
     * Create the close for the day, or recompute a draft (frozen
     * lines are replaced). Refused once locked.
     */
    public function createOrRefresh(Business $business, string $date, User $actor): DayClose
    {
        return DB::transaction(function () use ($business, $date, $actor): DayClose {
            /** @var DayClose|null $close */
            $close = DayClose::query()
                ->where('business_id', $business->getKey())
                ->whereDate('date', $date)
                ->lockForUpdate()
                ->first();

            if ($close !== null && $close->isLocked()) {
                throw ValidationException::withMessages([
                    'date' => trans('day_close.locked_frozen'),
                ]);
            }

            $computed = $this->compute($business, $date);
            $isNew = $close === null;

            if ($isNew) {
                $close = DayClose::create([
                    'business_id' => $business->getKey(),
                    'date' => $date,
                    'status' => DayClose::STATUS_OPEN,
                    'created_by' => $actor->getKey(),
                ]);
            }

            DayCloseLine::query()->where('day_close_id', $close->getKey())->delete();

            foreach ($computed as $row) {
                /** @var CashAccount $account */
                $account = $row['account'];

                DayCloseLine::create([
                    'day_close_id' => $close->getKey(),
                    'cash_account_id' => $account->getKey(),
                    'branch_id' => $account->branch_id,
                    'opening_balance' => $row['opening'],
                    'expected_close' => $row['expected'],
                    'actual_close' => null,
                    'variance' => null,
                    'categories' => $row['categories'],
                ]);
            }

            AuditLogger::record(
                $isNew ? 'day_close.created' : 'day_close.refreshed',
                $close,
                ['date' => $date],
                $actor,
                (int) $business->getKey(),
            );

            $close->refresh();

            return $close;
        });
    }

    /**
     * Record the counted/statement actual per account (draft only).
     * Variance is stored as actual − expected. An account with no
     * actual stays unmeasured (null), never zero.
     *
     * @param  array<int, string|null>  $actuals  [cash_account_id => amount|null]
     */
    public function recordActuals(DayClose $close, array $actuals, User $actor): DayClose
    {
        if ($close->isLocked()) {
            throw ValidationException::withMessages([
                'date' => trans('day_close.locked_frozen'),
            ]);
        }

        DB::transaction(function () use ($close, $actuals, $actor): void {
            /** @var list<DayCloseLine> $lines */
            $lines = $close->lines()->get()->all();
            $changes = [];

            foreach ($lines as $line) {
                $accountId = (int) $line->cash_account_id;

                if (! array_key_exists($accountId, $actuals)) {
                    continue;
                }

                $actual = $actuals[$accountId];
                $oldActual = $line->actual_close;

                if ($actual === null || $actual === '') {
                    $line->update(['actual_close' => null, 'variance' => null]);
                    $changes['account_'.$accountId] = ['old' => $oldActual, 'new' => null];

                    continue;
                }

                $variance = BigDecimal::of($actual)
                    ->minus(BigDecimal::of((string) $line->expected_close))
                    ->toScale(4, RoundingMode::HalfUp)
                    ->__toString();

                $line->update([
                    'actual_close' => BigDecimal::of($actual)->toScale(4, RoundingMode::HalfUp)->__toString(),
                    'variance' => $variance,
                ]);
                $changes['account_'.$accountId] = ['old' => $oldActual, 'new' => $actual];
            }

            AuditLogger::record('day_close.actuals_recorded', $close, $changes, $actor, (int) $close->business_id);
        });

        $close->refresh();

        return $close;
    }

    /** Lock the close: the snapshot freezes, backdated postings are refused. */
    public function lock(DayClose $close, ?string $note, User $actor): DayClose
    {
        if ($close->isLocked()) {
            throw ValidationException::withMessages([
                'date' => trans('day_close.already_locked'),
            ]);
        }

        $close->update([
            'status' => DayClose::STATUS_LOCKED,
            'locked_by' => $actor->getKey(),
            'locked_at' => CarbonImmutable::now(),
            'note' => $note,
        ]);

        AuditLogger::record(
            'day_close.locked',
            $close,
            ['date' => $close->dateString(), 'note' => $note],
            $actor,
            (int) $close->business_id,
        );

        $close->refresh();

        return $close;
    }

    public function isLocked(Business $business, string $date): bool
    {
        return DayClose::query()
            ->where('business_id', $business->getKey())
            ->whereDate('date', $date)
            ->where('status', DayClose::STATUS_LOCKED)
            ->exists();
    }

    /**
     * The day-lock guard (D6), used by both posting seams. Converts
     * the posting instant to the business timezone date, and refuses
     * when that date has a locked close — unless the actor holds
     * `day_close.post_backdated`, in which case the override is
     * audit-logged (the E9.13 evidence) and the posting proceeds.
     * A refusal throws a 422 with no persisted audit row: the guard
     * runs inside the caller's transaction, so an audit written
     * there rolls back with the refused posting.
     */
    public function assertNotLockedOrAllowed(Business $business, CarbonImmutable $at, User $actor): void
    {
        $tz = $business->timezone ?: 'Africa/Cairo';
        $date = $at->setTimezone($tz)->toDateString();

        /** @var DayClose|null $close */
        $close = DayClose::query()
            ->where('business_id', $business->getKey())
            ->whereDate('date', $date)
            ->where('status', DayClose::STATUS_LOCKED)
            ->first();

        if ($close === null) {
            return;
        }

        if (app(PermissionService::class)->userCan($actor, $business, 'day_close.post_backdated')) {
            AuditLogger::record(
                'day_close.backdated_override',
                $close,
                ['date' => $date, 'at' => $at->toDateTimeString()],
                $actor,
                (int) $business->getKey(),
            );

            return;
        }

        throw ValidationException::withMessages([
            'date' => trans('day_close.backdated_locked'),
        ]);
    }

    /**
     * Fresh computation vs the stored snapshot, per account: the
     * drift a locked close shows when the ledger moved after locking
     * (a backdated owner override). Informational — the snapshot is
     * never rewritten.
     *
     * @return array<int, array{account_id: int, stored_expected: string, fresh_expected: string, drift: string}>
     */
    public function recomputeDrift(DayClose $close): array
    {
        /** @var Business $business */
        $business = $close->business;
        $fresh = $this->compute($business, $close->dateString());

        $drift = [];

        /** @var list<DayCloseLine> $lines */
        $lines = $close->lines()->get()->all();

        foreach ($lines as $line) {
            $accountId = (int) $line->cash_account_id;
            $freshExpected = $fresh[$accountId]['expected'] ?? '0.0000';
            $difference = BigDecimal::of($freshExpected)
                ->minus(BigDecimal::of((string) $line->expected_close))
                ->toScale(4, RoundingMode::HalfUp)
                ->__toString();

            $drift[$accountId] = [
                'account_id' => (int) $line->cash_account_id,
                'stored_expected' => (string) $line->expected_close,
                'fresh_expected' => $freshExpected,
                'drift' => $difference,
            ];
        }

        // Accounts with fresh activity but no stored line (they were
        // inactive when the close was created): the whole fresh
        // expected is drift.
        foreach ($fresh as $accountId => $row) {
            if (isset($drift[$accountId])) {
                continue;
            }

            $drift[$accountId] = [
                'account_id' => (int) $accountId,
                'stored_expected' => '0.0000',
                'fresh_expected' => $row['expected'],
                'drift' => $row['expected'],
            ];
        }

        return $drift;
    }

    /**
     * The movement ids of one account on one day that contribute to
     * a category (E9.14): the drill-down filter for the movement
     * ledger. A customer_collection movement counts when its
     * allocation split (D4) has a non-zero share in the category;
     * every other type counts when its static category matches.
     *
     * @return list<int>
     */
    public function movementIdsForCategory(Business $business, string $date, int $accountId, string $category): array
    {
        [$start, $end] = $this->dayBounds($business, $date);

        /** @var list<CashAccountMovement> $movements */
        $movements = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->where('cash_account_id', $accountId)
            ->whereIn('posting_status', [CashAccountMovement::STATUS_POSTED, CashAccountMovement::STATUS_REVERSED])
            ->where('transaction_at', '>=', $start)
            ->where('transaction_at', '<', $end)
            ->orderBy('id')
            ->get()
            ->all();

        /** @var array<int, array{total: BigDecimal, parts: array<string, BigDecimal>}|null> $paymentCache */
        $paymentCache = [];
        $ids = [];

        foreach ($movements as $movement) {
            if ($movement->movement_type === 'opening_balance') {
                continue;
            }

            if ($movement->movement_type === 'customer_collection') {
                $parts = $this->collectionParts($movement, $business, $date, $paymentCache);

                if (isset($parts[$category]) && ! $parts[$category]->isZero()) {
                    $ids[] = (int) $movement->getKey();
                }

                continue;
            }

            if (DayCloseCategory::forMovementType((string) $movement->movement_type) === $category) {
                $ids[] = (int) $movement->getKey();
            }
        }

        return $ids;
    }

    /**
     * Σ signed_amount for one account before the given instant
     * (status posted or reversed — the balanceFor rule).
     */
    private function movementSum(int $accountId, ?CarbonImmutable $from, CarbonImmutable $to): string
    {
        $query = CashAccountMovement::query()
            ->where('cash_account_id', $accountId)
            ->whereIn('posting_status', [CashAccountMovement::STATUS_POSTED, CashAccountMovement::STATUS_REVERSED])
            ->where('transaction_at', '<', $to);

        if ($from !== null) {
            $query->where('transaction_at', '>=', $from);
        }

        return (string) $query->sum('signed_amount');
    }

    /**
     * A customer_collection movement, split by what its payment
     * was allocated to (D4): the share on invoices posted the
     * close date is a sale receipt, the share on older invoices is
     * a collection, the payment's unallocated remainder is a
     * customer advance. The parts sum exactly to the movement
     * amount. When the payment cannot be resolved, the whole
     * movement is a collection.
     *
     * @param  array<int, array{total: BigDecimal, parts: array<string, BigDecimal>}|null>  $cache
     * @return array<string, BigDecimal>
     */
    private function collectionParts(CashAccountMovement $movement, Business $business, string $date, array &$cache): array
    {
        $amount = BigDecimal::of((string) $movement->signed_amount);
        $paymentId = (int) $movement->source_id;

        if ($movement->source_type !== 'payment' || $paymentId === 0) {
            return [DayCloseCategory::COLLECTIONS => $amount];
        }

        if (! array_key_exists($paymentId, $cache)) {
            $cache[$paymentId] = $this->paymentParts($business, $paymentId, $date);
        }

        $entry = $cache[$paymentId];

        if ($entry === null || $entry['parts'] === []) {
            return [DayCloseCategory::COLLECTIONS => $amount];
        }

        $parts = $entry['parts'];
        $total = $entry['total'];

        if (count($parts) === 1 || $total->isZero()) {
            $category = (string) array_key_first($parts);

            return [$category => $amount];
        }

        // Pro-rata by allocation amount, half-up 4dp; the rounding
        // remainder lands on the largest share so the parts sum
        // exactly to the movement amount.
        $shares = [];
        $largest = null;
        $largestAmount = null;

        foreach ($parts as $category => $partAmount) {
            $shares[$category] = $amount->multipliedBy($partAmount)->dividedBy($total, 4, RoundingMode::HalfUp);

            if ($largestAmount === null || $partAmount->isGreaterThan($largestAmount)) {
                $largest = $category;
                $largestAmount = $partAmount;
            }
        }

        $sum = BigDecimal::zero();

        foreach ($shares as $share) {
            $sum = $sum->plus($share);
        }

        $remainder = $amount->minus($sum);

        // $largest is always set here: empty and single-part splits
        // returned early above, so the loop ran at least twice.
        if (! $remainder->isZero()) {
            $shares[$largest] = $shares[$largest]->plus($remainder);
        }

        return $shares;
    }

    /**
     * One payment's allocation split (D4): per category, the
     * allocated amount. Returns null when the payment cannot be
     * found.
     *
     * @return array{total: BigDecimal, parts: array<string, BigDecimal>}|null
     */
    private function paymentParts(Business $business, int $paymentId, string $date): ?array
    {
        $payment = Payment::query()
            ->where('business_id', $business->getKey())
            ->where('id', $paymentId)
            ->with(['allocations' => fn ($query) => $query->where('status', PaymentAllocation::STATUS_ACTIVE)])
            ->first();

        if ($payment === null) {
            return null;
        }

        $tz = $business->timezone ?: 'Africa/Cairo';
        $total = BigDecimal::of((string) $payment->total_amount);

        /** @var array<string, BigDecimal> $parts */
        $parts = [];

        $invoiceIds = [];

        foreach ($payment->allocations as $allocation) {
            if ($allocation->allocatable_type === 'sales_invoice') {
                $invoiceIds[] = (int) $allocation->allocatable_id;
            }
        }

        $invoices = $invoiceIds === [] ? collect() : SalesInvoice::query()
            ->where('business_id', $business->getKey())
            ->whereIn('id', array_values(array_unique($invoiceIds)))
            ->get(['id', 'posted_at'])
            ->keyBy('id');

        $allocated = BigDecimal::zero();

        foreach ($payment->allocations as $allocation) {
            $allocatedAmount = BigDecimal::of((string) $allocation->allocated_amount);
            $allocated = $allocated->plus($allocatedAmount);

            $category = DayCloseCategory::COLLECTIONS;

            if ($allocation->allocatable_type === 'sales_invoice') {
                /** @var SalesInvoice|null $invoice */
                $invoice = $invoices->get((int) $allocation->allocatable_id);
                $postedDate = $invoice?->posted_at?->copy()->setTimezone($tz)->toDateString();
                $category = $postedDate === $date
                    ? DayCloseCategory::SALES_RECEIPTS
                    : DayCloseCategory::COLLECTIONS;
            }

            $parts[$category] ??= BigDecimal::zero();
            $parts[$category] = $parts[$category]->plus($allocatedAmount);
        }

        $unallocated = $total->minus($allocated);

        if ($unallocated->isPositive()) {
            $parts[DayCloseCategory::CUSTOMER_ADVANCES] ??= BigDecimal::zero();
            $parts[DayCloseCategory::CUSTOMER_ADVANCES] = $parts[DayCloseCategory::CUSTOMER_ADVANCES]->plus($unallocated);
        }

        return ['total' => $total, 'parts' => $parts];
    }
}
