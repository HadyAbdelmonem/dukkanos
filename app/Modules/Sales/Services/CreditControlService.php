<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Services\ApprovalService;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * The F8.6 credit control: the customer's
 * credit limit and the overdue-balance
 * block rule.
 *
 * Credit is created at posting, not at
 * drafting — a posted invoice with no
 * payment IS a credit sale, and a checkout
 * that pays in full creates no credit at
 * all. So the enforcement lives in the
 * post action (with the amount being paid
 * in the same operation subtracted), and
 * the preview only shows the position.
 *
 * The walk-in customer is cash-only
 * (F5.3): any credit to them is a hard
 * block whatever the policy. The limit
 * policy (allow / warn / block /
 * approval) governs the customer's
 * credit limit only; the overdue block is
 * its own rule — an overdue outstanding
 * above the business threshold always
 * needs a manager approval (unless the
 * policy is `allow`, which disables the
 * whole check).
 *
 * An approval covers ONE posting (the
 * F8.5 one-save rule); the post honours
 * a recorded `credit_override` for the
 * invoice.
 */
final class CreditControlService
{
    public const ACTION_CREDIT_OVERRIDE = 'credit_override';

    public function __construct(
        private readonly ApprovalService $approvals,
        private readonly CollectionAgingService $aging,
    ) {}

    /**
     * The age (in days) of the customer's OLDEST overdue POSTED
     * invoice, or null when nothing is overdue. The F9.6
     * days-block rule reads this through the aging service, so
     * the worklist and the credit check can never disagree
     * about what "overdue" means.
     */
    public function oldestOverdueAgeDays(Business $business, Customer $customer, CarbonImmutable $today): ?int
    {
        return $this->aging->oldestOverdueAgeDays($business, $customer, $today);
    }

    /**
     * What POSTED sales returns took off a
     * set of invoices (F8.9), keyed by
     * invoice id: a return linked to an
     * invoice reduces it by total − applied,
     * a return applied to an invoice reduces
     * it by applied.
     *
     * @param  list<int>  $invoiceIds
     * @return array<int, BigDecimal>
     */
    private function returnsByInvoice(Business $business, array $invoiceIds): array
    {
        if ($invoiceIds === []) {
            return [];
        }

        $byInvoice = [];

        $linked = SalesReturn::query()
            ->selectRaw('sales_invoice_id, SUM(total_amount - applied_amount) as returns_total')
            ->where('business_id', $business->getKey())
            ->whereIn('sales_invoice_id', $invoiceIds)
            ->where('status', SalesReturn::STATUS_POSTED)
            ->groupBy('sales_invoice_id')
            ->pluck('returns_total', 'sales_invoice_id');

        foreach ($linked as $invoiceId => $amount) {
            $byInvoice[(int) $invoiceId] = BigDecimal::of((string) $amount);
        }

        $applied = SalesReturn::query()
            ->selectRaw('applied_to_invoice_id, SUM(applied_amount) as returns_total')
            ->where('business_id', $business->getKey())
            ->whereIn('applied_to_invoice_id', $invoiceIds)
            ->where('status', SalesReturn::STATUS_POSTED)
            ->groupBy('applied_to_invoice_id')
            ->pluck('returns_total', 'applied_to_invoice_id');

        foreach ($applied as $invoiceId => $amount) {
            $byInvoice[(int) $invoiceId] = ($byInvoice[(int) $invoiceId] ?? BigDecimal::zero())
                ->plus(BigDecimal::of((string) $amount));
        }

        return $byInvoice;
    }

    /**
     * The customer's outstanding receivable:
     * the total of their POSTED invoices
     * minus the active allocations on them
     * and minus what POSTED sales returns
     * took off (F8.9).
     * Two aggregates, never per-invoice
     * queries.
     */
    public function outstandingFor(Business $business, Customer $customer): BigDecimal
    {
        $invoices = SalesInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('customer_id', $customer->getKey())
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->get(['id', 'total_amount', 'exchange_rate']);

        if ($invoices->isEmpty()) {
            return BigDecimal::zero();
        }

        $ids = $invoices->pluck('id')->all();

        $allocatedByInvoice = PaymentAllocation::query()
            ->selectRaw('allocatable_id, SUM(allocated_amount) as allocated')
            ->where('allocatable_type', 'sales_invoice')
            ->whereIn('allocatable_id', array_map(fn (int $id): string => (string) $id, $ids))
            ->where('status', PaymentAllocation::STATUS_ACTIVE)
            ->groupBy('allocatable_id')
            ->pluck('allocated', 'allocatable_id');

        $returnsByInvoice = $this->returnsByInvoice($business, $ids);

        $outstanding = BigDecimal::zero();

        foreach ($invoices as $invoice) {
            // F14.6: the invoice total, the allocations and the
            // returns are all in the INVOICE's currency — the
            // outstanding is the remaining foreign balance at
            // the invoice's stored rate, summed in base.
            $balance = BigDecimal::of((string) $invoice->total_amount)
                ->minus(BigDecimal::of((string) ($allocatedByInvoice[(string) $invoice->getKey()] ?? '0')))
                ->minus($returnsByInvoice[(int) $invoice->getKey()] ?? BigDecimal::zero())
                ->multipliedBy(BigDecimal::of((string) $invoice->exchange_rate));

            $outstanding = $outstanding->plus($balance);
        }

        return $outstanding->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * The part of the outstanding that is
     * OVERDUE: posted invoices whose due
     * date (posted_at + the customer's
     * payment terms) is before today, and
     * which still have a balance. The
     * per-invoice outstanding is total −
     * active allocations.
     */
    public function overdueOutstandingFor(Business $business, Customer $customer, CarbonImmutable $today): BigDecimal
    {
        $terms = (int) $customer->payment_terms_days;
        $cutoff = $today->subDays($terms)->toDateString();

        $invoices = SalesInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('customer_id', $customer->getKey())
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->whereDate('posted_at', '<', $cutoff)
            ->get(['id', 'total_amount', 'exchange_rate']);

        if ($invoices->isEmpty()) {
            return BigDecimal::zero();
        }

        $ids = $invoices->pluck('id')->all();

        $allocatedByInvoice = PaymentAllocation::query()
            ->selectRaw('allocatable_id, SUM(allocated_amount) as allocated')
            ->where('allocatable_type', 'sales_invoice')
            ->whereIn('allocatable_id', array_map(fn (int $id): string => (string) $id, $ids))
            ->where('status', PaymentAllocation::STATUS_ACTIVE)
            ->groupBy('allocatable_id')
            ->pluck('allocated', 'allocatable_id');

        $overdue = BigDecimal::zero();
        $returnsByInvoice = $this->returnsByInvoice($business, $ids);

        foreach ($invoices as $invoice) {
            $balance = BigDecimal::of((string) $invoice->total_amount)
                ->minus(BigDecimal::of((string) ($allocatedByInvoice[(string) $invoice->getKey()] ?? '0')))
                ->minus($returnsByInvoice[(int) $invoice->getKey()] ?? BigDecimal::zero())
                ->multipliedBy(BigDecimal::of((string) $invoice->exchange_rate));

            if ($balance->isGreaterThan(BigDecimal::zero())) {
                $overdue = $overdue->plus($balance);
            }
        }

        return $overdue->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * The credit position for the preview
     * (display only — the enforcement never
     * trusts it; the post action re-checks
     * from the current ledger).
     *
     * The position is computed on the UNPAID
     * part of the invoice: what is being paid
     * in the same operation never counts as
     * credit, so a cash sale to a zero-limit
     * customer does not read as over the
     * limit. `$unpaidAmount` defaults to the
     * full invoice total (the old callers'
     * behaviour) when omitted.
     *
     * @return array{outstanding: string, limit: string, overdue_outstanding: string, unpaid_amount: string, would_exceed_limit: bool, has_overdue: bool, oldest_overdue_age_days: int|null, has_overdue_days: bool, needs_approval: bool}
     */
    public function creditPosition(Business $business, Customer $customer, string $invoiceTotal, CarbonImmutable $today, ?string $unpaidAmount = null): array
    {
        $outstanding = $this->outstandingFor($business, $customer);
        $overdue = $this->overdueOutstandingFor($business, $customer, $today);
        $limit = BigDecimal::of((string) ($customer->credit_limit ?? '0.0000'));
        $unpaid = BigDecimal::of($unpaidAmount ?? $invoiceTotal);

        if ($unpaid->isNegative()) {
            $unpaid = BigDecimal::zero();
        }

        $after = $outstanding->plus($unpaid);

        $policy = $business->settings->credit_policy ?? BusinessSettings::CREDIT_WARN;
        $threshold = BigDecimal::of((string) ($business->settings->overdue_block_threshold ?? '0.0000'));

        // A customer with no credit limit set (zero) has nothing to
        // exceed: 0 of 0 used to fire the warning on every cash sale
        // and train the owner to ignore it.
        $wouldExceed = $limit->isPositive() && $after->isGreaterThan($limit);
        $hasOverdue = $overdue->isGreaterThan($threshold);

        // The F9.6 days dimension, same rule as the check: the
        // oldest overdue age against the business setting (null
        // disables it).
        $maxAgeDays = $business->settings->collection_block_overdue_days;
        $oldestAge = $this->oldestOverdueAgeDays($business, $customer, $today);
        $hasOverdueDays = $maxAgeDays !== null && $oldestAge !== null && $oldestAge > (int) $maxAgeDays;

        return [
            'outstanding' => $outstanding->toScale(4, RoundingMode::HalfUp)->__toString(),
            'limit' => $limit->toScale(4, RoundingMode::HalfUp)->__toString(),
            'overdue_outstanding' => $overdue->toScale(4, RoundingMode::HalfUp)->__toString(),
            'unpaid_amount' => $unpaid->toScale(4, RoundingMode::HalfUp)->__toString(),
            'would_exceed_limit' => $wouldExceed,
            'has_overdue' => $hasOverdue,
            'oldest_overdue_age_days' => $oldestAge,
            'has_overdue_days' => $hasOverdueDays,
            'needs_approval' => $policy !== BusinessSettings::CREDIT_ALLOW
                && ($hasOverdue || $hasOverdueDays || ($wouldExceed && $policy === BusinessSettings::CREDIT_APPROVAL)),
        ];
    }

    /**
     * Enforce the credit rules for a posting.
     * Returns [warnings, violations]; a hard
     * block throws 422. The new credit is
     * the invoice total minus what is being
     * paid in the same operation — a fully
     * paid sale creates no credit and is
     * never checked — minus any offset that
     * settles in the same operation (F8.9:
     * an exchange return applied to this
     * invoice is not new credit).
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    public function check(Business $business, Customer $customer, string $invoiceTotal, string $payingNow, CarbonImmutable $today, string $offsetAmount = '0'): array
    {
        $newCredit = BigDecimal::of($invoiceTotal)
            ->minus(BigDecimal::of($payingNow))
            ->minus(BigDecimal::of($offsetAmount));

        if ($newCredit->isLessThanOrEqualTo(BigDecimal::zero())) {
            return [[], []];
        }

        // The walk-in is cash-only, whatever
        // the policy (F5.3).
        if ($customer->is_walk_in) {
            throw ValidationException::withMessages([
                'customer_id' => trans('sales.walkin_credit_refused'),
            ]);
        }

        $policy = $business->settings->credit_policy ?? BusinessSettings::CREDIT_WARN;

        if ($policy === BusinessSettings::CREDIT_ALLOW) {
            return [[], []];
        }

        $warnings = [];
        $violations = [];

        $outstanding = $this->outstandingFor($business, $customer);
        $limit = BigDecimal::of((string) ($customer->credit_limit ?? '0.0000'));
        $after = $outstanding->plus($newCredit);

        if ($after->isGreaterThan($limit)) {
            $payload = [
                'type' => 'credit_limit',
                'outstanding' => $outstanding->toScale(4, RoundingMode::HalfUp)->__toString(),
                'limit' => $limit->toScale(4, RoundingMode::HalfUp)->__toString(),
                'after' => $after->toScale(4, RoundingMode::HalfUp)->__toString(),
            ];

            match ($policy) {
                BusinessSettings::CREDIT_WARN => $warnings[] = $payload,
                BusinessSettings::CREDIT_BLOCK => throw ValidationException::withMessages([
                    'customer_id' => trans('sales.credit_limit_exceeded', [
                        'after' => $payload['after'],
                        'limit' => $payload['limit'],
                    ]),
                ]),
                default => $violations[] = $payload,
            };
        }

        $threshold = BigDecimal::of((string) ($business->settings->overdue_block_threshold ?? '0.0000'));
        $overdue = $this->overdueOutstandingFor($business, $customer, $today);

        if ($overdue->isGreaterThan($threshold)) {
            $violations[] = [
                'type' => 'overdue_balance',
                'overdue_outstanding' => $overdue->toScale(4, RoundingMode::HalfUp)->__toString(),
                'threshold' => $threshold->toScale(4, RoundingMode::HalfUp)->__toString(),
            ];
        }

        // The F9.6 days dimension: when the business set a maximum
        // overdue age, a credit sale is refused (or needs a manager
        // override, like every other violation) when the customer's
        // oldest overdue invoice is older than that many days.
        // Null disables the rule entirely.
        $maxAgeDays = $business->settings->collection_block_overdue_days;
        $oldestAge = $this->oldestOverdueAgeDays($business, $customer, $today);

        if ($maxAgeDays !== null && $oldestAge !== null && $oldestAge > (int) $maxAgeDays) {
            $violations[] = [
                'type' => 'collection_overdue_days',
                'oldest_age_days' => $oldestAge,
                'threshold_days' => (int) $maxAgeDays,
            ];
        }

        return [$warnings, $violations];
    }

    /**
     * When violations need an approval, verify
     * the payload and return [approver, reason];
     * with no violations, null. A missing or
     * invalid payload throws 422 and nothing
     * is written.
     *
     * @param  list<array<string, mixed>>  $violations
     * @param  array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null  $approval
     * @return array{0: User, 1: string}|null
     */
    public function verifyIfNeeded(Business $business, User $maker, array $violations, ?array $approval): ?array
    {
        if ($violations === []) {
            return null;
        }

        $approver = $this->approvals->verifyApprover($business, $maker, $approval, 'sales.approve_credit');

        if ($approver === null) {
            throw ValidationException::withMessages([
                'approval' => trans('sales.credit_approval_required'),
            ]);
        }

        return [$approver, trim((string) ($approval['reason'] ?? ''))];
    }

    /**
     * Record an approved inline credit
     * approval on the invoice. The
     * approvable must already exist.
     */
    public function recordApproval(
        Business $business,
        User $maker,
        User $approver,
        SalesInvoice $invoice,
        string $reason,
    ): void {
        $this->approvals->recordOverride(
            $business,
            $maker,
            $approver,
            $invoice,
            self::ACTION_CREDIT_OVERRIDE,
            (string) $invoice->total_amount,
            $reason,
            'sales.approve_credit',
        );
    }

    public function hasApprovedOverride(Business $business, SalesInvoice $invoice): bool
    {
        return $this->approvals->hasApprovedRequest(
            $business,
            self::ACTION_CREDIT_OVERRIDE,
            $invoice,
        );
    }
}
