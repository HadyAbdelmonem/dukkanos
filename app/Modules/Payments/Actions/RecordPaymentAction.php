<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Actions\Action;
use App\Modules\Business\Actions\RecordCashMovementAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Fx\Support\CurrencyConverter;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer as PartyCustomer;
use App\Modules\Parties\Models\Supplier as PartySupplier;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Services\PaymentPostingService;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Tax\Models\WithholdingDeduction;
use App\Modules\Tax\Models\WithholdingRule;
use App\Modules\Tax\Services\WithholdingCalculator;
use App\Modules\Tax\Services\WithholdingRuleResolver;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Records a payment / receipt (F5.6) — the
 * one reusable workflow for sales,
 * collections, supplier payments, expenses,
 * returns/refunds. Splits must sum to the
 * total exactly (decimal math); allocations
 * are validated against the document
 * registry; the overpayment stays as
 * explicit unapplied credit (never
 * revenue); the journal posts in the same
 * transaction. Idempotency (E5.21): same
 * key + same payload → the original
 * payment; same key + different payload →
 * HTTP 409.
 *
 * @param  array{payment_type: string, party_type?: string|null, party_id?: int|string|null, branch_id?: int|string|null, payment_date?: string|null, total_amount: string, currency?: string, notes?: string|null, refunds_payment_id?: int|string|null}  $data
 * @param  array<int, array{payment_method_id: int, cash_account_id: int, amount: string, external_reference?: string|null}>  $splits
 * @param  array<int, array{allocatable_type: string, allocatable_id: string|int, allocated_amount: string}>  $allocations
 */
final class RecordPaymentAction extends Action
{
    protected function handle(mixed ...$args): Payment
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $data, $splits, $allocations, $idempotencyKey, $actor] = $args;
        $withholding = $args[6] ?? null;
        $businessId = (int) $business->getKey();

        // Boundary normalisation (v3 item 6): form-encoded
        // clients send ids as numeric strings ("1"), and the
        // `integer` rule accepts them without casting — so the
        // string used to reach guardParty(?int) and throw a
        // TypeError 500. Cast every id up front (before the
        // hash, so "1" and 1 share one idempotency hash); a
        // non-numeric id is a validation error in Arabic,
        // never a TypeError.
        [$data, $splits, $allocations, $withholding] = $this->normaliseIds($data, $splits, $allocations, $withholding);

        $hash = self::requestHash($businessId, $data, $splits, $allocations, $withholding);

        $existing = Payment::query()
            ->where('business_id', $businessId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $this->resolveExisting($existing, $hash);
        }

        try {
            return DB::transaction(function () use ($business, $businessId, $data, $splits, $allocations, $idempotencyKey, $hash, $actor, $withholding): Payment {
                return $this->create($business, $businessId, $data, $splits, $allocations, $idempotencyKey, $hash, $actor, $withholding);
            });
        } catch (QueryException $e) {
            // A racing worker inserted the same key first (the unique
            // index is the guard) — re-read and apply the hash rule.
            if (! str_contains($e->getMessage(), 'payments_business_key_unique')) {
                throw $e;
            }

            $existing = Payment::query()
                ->where('business_id', $businessId)
                ->where('idempotency_key', $idempotencyKey)
                ->firstOrFail();

            return $this->resolveExisting($existing, $hash);
        }
    }

    private function resolveExisting(Payment $existing, string $hash): Payment
    {
        if (hash_equals($existing->request_hash, $hash)) {
            return $existing;
        }

        throw new HttpException(409, trans('payments.idempotency_conflict'));
    }

    /**
     * Cast every id that reaches a typed (?int) parameter.
     * Numeric strings become ints; a non-numeric id is a
     * validation error (Arabic), never a TypeError 500.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $splits
     * @param  array<int, array<string, mixed>>  $allocations
     * @param  array<string, mixed>|null  $withholding
     * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>, 2: array<int, array<string, mixed>>, 3: array<string, mixed>|null}
     */
    private function normaliseIds(array $data, array $splits, array $allocations, ?array $withholding): array
    {
        $data['party_id'] = $this->intId($data['party_id'] ?? null, 'party_id', trans('payments.party'));
        $data['branch_id'] = $this->intId($data['branch_id'] ?? null, 'branch_id', trans('payments.branch'));
        $data['refunds_payment_id'] = $this->intId($data['refunds_payment_id'] ?? null, 'refunds_payment_id', trans('payments.payment'));

        foreach ($splits as $index => $split) {
            $splits[$index]['payment_method_id'] = $this->intId(
                $split['payment_method_id'] ?? null,
                'splits.'.$index.'.payment_method_id',
                trans('payment_methods.method'),
            );
            $splits[$index]['cash_account_id'] = $this->intId(
                $split['cash_account_id'] ?? null,
                'splits.'.$index.'.cash_account_id',
                trans('payments.account'),
            );
        }

        foreach ($allocations as $index => $allocation) {
            // The registry accepts string|int; normalise numeric
            // strings so the hash and the guards see one shape.
            // A non-numeric id simply resolves to no document
            // (document_unknown) — it never reaches a typed param.
            if (isset($allocation['allocatable_id']) && is_numeric($allocation['allocatable_id'])) {
                $allocations[$index]['allocatable_id'] = (int) $allocation['allocatable_id'];
            }
        }

        if ($withholding !== null && isset($withholding['rule_id'])) {
            $withholding['rule_id'] = $this->intId($withholding['rule_id'], 'withholding.rule_id', trans('withholding.rules'));
        }

        return [$data, $splits, $allocations, $withholding];
    }

    private function intId(mixed $value, string $field, string $attributeLabel): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (filter_var($value, FILTER_VALIDATE_INT) !== false) {
            return (int) $value;
        }

        throw ValidationException::withMessages([
            $field => trans('validation.integer', ['attribute' => $attributeLabel]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $splits
     * @param  array<int, array<string, mixed>>  $allocations
     */
    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $splits
     * @param  array<int, array<string, mixed>>  $allocations
     * @param  array{rule_id?: int, base_amount?: string|null}|null  $withholding
     */
    public static function requestHash(int $businessId, array $data, array $splits, array $allocations, ?array $withholding = null): string
    {
        $canonical = [
            'business_id' => $businessId,
            'withholding' => $withholding === null ? null : [
                'rule_id' => $withholding['rule_id'] ?? null,
                'base_amount' => isset($withholding['base_amount']) ? (string) BigDecimal::of($withholding['base_amount'])->toScale(4) : null,
            ],
            'payment_type' => $data['payment_type'],
            'party_type' => $data['party_type'] ?? null,
            'party_id' => $data['party_id'] ?? null,
            'branch_id' => $data['branch_id'] ?? null,
            'payment_date' => $data['payment_date'] ?? null,
            'total_amount' => (string) BigDecimal::of($data['total_amount'])->toScale(4),
            'currency' => $data['currency'] ?? 'EGP',
            'notes' => $data['notes'] ?? null,
            'refunds_payment_id' => $data['refunds_payment_id'] ?? null,
            'splits' => array_map(fn (array $split) => [
                'payment_method_id' => $split['payment_method_id'],
                'cash_account_id' => $split['cash_account_id'],
                'amount' => (string) BigDecimal::of($split['amount'])->toScale(4),
                'external_reference' => $split['external_reference'] ?? null,
            ], $splits),
            'allocations' => array_map(fn (array $allocation) => [
                'allocatable_type' => $allocation['allocatable_type'],
                'allocatable_id' => (string) $allocation['allocatable_id'],
                'allocated_amount' => (string) BigDecimal::of($allocation['allocated_amount'])->toScale(4),
            ], $allocations),
        ];

        return hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $splits
     * @param  array<int, array<string, mixed>>  $allocations
     */
    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $splits
     * @param  array<int, array<string, mixed>>  $allocations
     * @param  array{rule_id?: int, base_amount?: string|null}|null  $withholding
     */
    private function create(Business $business, int $businessId, array $data, array $splits, array $allocations, string $idempotencyKey, string $hash, User $actor, ?array $withholding = null): Payment
    {
        $total = BigDecimal::of($data['total_amount']);

        if (! $total->isPositive()) {
            throw ValidationException::withMessages([
                'total_amount' => trans('payments.total_positive'),
            ]);
        }

        // Batch D: the payment date (nullable = today). It
        // dates the journal, the movements, the FX rate and
        // the withholding period; a future date is refused.
        $paymentDate = isset($data['payment_date']) && $data['payment_date'] !== ''
            ? CarbonImmutable::parse((string) $data['payment_date'])->startOfDay()
            : CarbonImmutable::today();

        if ($paymentDate->toDateString() > CarbonImmutable::now($business->timezone ?: 'Africa/Cairo')->toDateString()) {
            throw ValidationException::withMessages([
                'payment_date' => trans('payments.payment_date_future'),
            ]);
        }

        // Today keeps the live timestamp (unchanged behaviour);
        // a backdated payment posts at the start of its day.
        if ($paymentDate->isToday()) {
            $paymentDate = CarbonImmutable::now();
        }

        $currency = $data['currency'] ?? $business->base_currency;
        $partyType = $data['party_type'] ?? null;
        $partyId = $data['party_id'] ?? null;

        // F14.2: the payment's rate is resolved at the payment date —
        // the hardcoded 1 it used to carry made every foreign
        // payment's journal wrong in base. Base -> 1; a foreign
        // currency with no rate in force is refused.
        $exchangeRate = (string) app(CurrencyConverter::class)
            ->rateFor($business, $currency, $paymentDate)
            ->toScale(8, RoundingMode::HalfUp);

        // F13.2: the withholding plan is resolved BEFORE the
        // guards (the base needs the allocations), but the
        // submitted splits still carry the FULL total — the
        // reduction to the net cash happens after the guards
        // pass, below.
        $plan = $this->resolveWithholding($business, $data, $splits, $allocations, $total, $currency, $withholding, $paymentDate);

        $this->guardParty($businessId, $partyType, $partyId);
        $this->guardSplits($businessId, $data, $splits, $total);
        $splits = $this->applyWithholdingToSplits($splits, $plan);
        $this->guardAllocations($business, $partyType, $partyId, $currency, $allocations, $total, $paymentDate);

        $hasDuplicateReference = $this->findDuplicateReference($businessId, $splits);

        if ($hasDuplicateReference && $business->settings !== null && (bool) $business->settings->duplicate_reference_block) {
            throw ValidationException::withMessages([
                'splits' => trans('payments.duplicate_reference_blocked'),
            ]);
        }

        $documentNumber = app(DocumentNumberService::class)->next($businessId, $data['branch_id'] ?? null, 'payment', 'PAY-');

        $payment = Payment::create([
            'business_id' => $businessId,
            'branch_id' => $data['branch_id'] ?? null,
            'document_number' => $documentNumber,
            'payment_date' => $paymentDate->toDateString(),
            'payment_type' => $data['payment_type'],
            'party_id' => $partyId,
            'party_type' => $partyType,
            'total_amount' => (string) $total->toScale(4),
            'currency' => $currency,
            'exchange_rate' => $exchangeRate,
            'status' => Payment::STATUS_POSTED,
            'idempotency_key' => $idempotencyKey,
            'request_hash' => $hash,
            'has_duplicate_reference' => $hasDuplicateReference,
            'refunds_payment_id' => $data['refunds_payment_id'] ?? null,
            'notes' => $data['notes'] ?? null,
            'created_by' => $actor->getKey(),
        ]);

        foreach ($splits as $split) {
            $payment->splits()->create([
                'payment_method_id' => $split['payment_method_id'],
                'cash_account_id' => $split['cash_account_id'],
                'amount' => (string) BigDecimal::of($split['amount'])->toScale(4),
                'external_reference' => $split['external_reference'] ?? null,
                'verification_status' => 'staff_recorded',
            ]);
        }

        foreach ($this->mergedAllocations($allocations) as $allocation) {
            $payment->allocations()->create([
                'allocatable_type' => $allocation['allocatable_type'],
                'allocatable_id' => (string) $allocation['allocatable_id'],
                'allocated_amount' => (string) BigDecimal::of($allocation['allocated_amount'])->toScale(4),
                'status' => PaymentAllocation::STATUS_ACTIVE,
            ]);
        }

        $deduction = null;

        if ($plan !== null) {
            $deduction = WithholdingDeduction::create([
                'business_id' => $businessId,
                'payment_id' => $payment->getKey(),
                'rule_id' => $plan['rule']->getKey(),
                'direction' => $plan['direction'],
                'party_type' => $partyType,
                'party_id' => $partyId,
                'category' => $plan['rule']->category,
                'rate' => $plan['rule']->rate,
                'base_amount' => (string) $plan['base']->toScale(4),
                'withheld_amount' => (string) $plan['withheld']->toScale(4),
                'status' => WithholdingDeduction::STATUS_PENDING,
                'period_start' => app(WithholdingCalculator::class)->quarterStart($paymentDate)->format('Y-m-d'),
            ]);
        }

        app(PaymentPostingService::class)->postForPayment($business, $payment, $actor, $paymentDate, $deduction);

        // The ledger half (F5.7): one movement per split, in the same
        // transaction. A credit refund has no splits, so it writes no
        // movement (E5.7 — no fake cash outflow). The type reflects
        // the payment's purpose: a receipt with allocations is a
        // collection, one without is an advance.
        $this->recordMovements($business, $payment, $actor, $paymentDate);

        $auditChanges = [
            'document_number' => $documentNumber,
            'status' => ['old' => null, 'new' => Payment::STATUS_POSTED],
            'posted_by' => $payment->posted_by,
            'confirmed_by' => $payment->approved_by,
            'payment_type' => $data['payment_type'],
            'total_amount' => (string) $total->toScale(4),
        ];

        if ($deduction !== null) {
            $auditChanges['withholding_deduction_id'] = $deduction->getKey();
            $auditChanges['withheld_amount'] = (string) $plan['withheld']->toScale(4);
        }

        AuditLogger::record('payments.recorded', $payment, $auditChanges, $actor, $businessId);

        return $payment;
    }

    private function recordMovements(Business $business, Payment $payment, User $actor, CarbonImmutable $paymentDate): void
    {
        $hasAllocations = $payment->allocations()->where('status', PaymentAllocation::STATUS_ACTIVE)->exists();

        $movementType = match ([$payment->payment_type, $payment->party_type]) {
            [Payment::TYPE_RECEIPT, 'customer'] => $hasAllocations ? 'customer_collection' : 'customer_advance',
            [Payment::TYPE_PAYMENT, 'supplier'] => $hasAllocations ? 'supplier_payment' : 'supplier_advance',
            [Payment::TYPE_PAYMENT, 'customer'] => 'customer_refund',
            [Payment::TYPE_PAYMENT, null] => 'expense_payout',
            default => throw ValidationException::withMessages([
                'payment_type' => trans('payments.movement_unsupported'),
            ]),
        };

        // F6.9 (ADR-006): the cash/payment
        // family locks cash accounts in ONE
        // ascending pass. The payment record
        // keeps the splits in their submitted
        // order; only the movement-writing
        // pass is sorted.
        $splitsByAccount = $payment->splits->sortBy('cash_account_id')->values();

        foreach ($splitsByAccount as $split) {
            $account = CashAccount::query()->where('id', $split->cash_account_id)->firstOrFail();

            app(RecordCashMovementAction::class)(
                $business,
                $account,
                $payment->payment_type === Payment::TYPE_RECEIPT
                    ? CashAccountMovement::DIRECTION_IN
                    : CashAccountMovement::DIRECTION_OUT,
                $split->amount,
                $payment->currency,
                $movementType,
                'payment',
                $payment->getKey(),
                $payment->document_number,
                [
                    'counterparty_id' => $payment->party_id,
                    'counterparty_type' => $payment->party_type,
                    'payment_method_id' => $split->payment_method_id,
                    'external_reference' => $split->external_reference,
                    'transaction_at' => $paymentDate,
                ],
                $actor,
            );
        }
    }

    private function guardParty(int $businessId, ?string $partyType, ?int $partyId): void
    {
        if ($partyType === null && $partyId === null) {
            return;
        }

        if ($partyType === 'customer') {
            $exists = PartyCustomer::query()->where('business_id', $businessId)->where('id', $partyId)->exists();
        } elseif ($partyType === 'supplier') {
            $exists = PartySupplier::query()->where('business_id', $businessId)->where('id', $partyId)->exists();
        } else {
            throw ValidationException::withMessages([
                'party_type' => trans('payments.party_type_invalid'),
            ]);
        }

        if (! $exists) {
            throw ValidationException::withMessages([
                'party_id' => trans('payments.party_foreign'),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $splits
     */
    private function guardSplits(int $businessId, array $data, array $splits, BigDecimal $total): void
    {
        $isCreditRefund = $data['payment_type'] === Payment::TYPE_PAYMENT
            && ($data['party_type'] ?? null) === 'customer'
            && $splits === [];

        if ($splits === [] && ! $isCreditRefund) {
            throw ValidationException::withMessages([
                'splits' => trans('payments.splits_required'),
            ]);
        }

        $sum = BigDecimal::zero();

        foreach ($splits as $splitIndex => $split) {
            $amount = BigDecimal::of($split['amount']);

            if (! $amount->isPositive()) {
                throw ValidationException::withMessages([
                    'splits' => trans('payments.split_amount_positive'),
                ]);
            }

            $sum = $sum->plus($amount);

            /** @var PaymentMethod|null $method */
            $method = PaymentMethod::query()
                ->where('business_id', $businessId)
                ->where('id', $split['payment_method_id'])
                ->first();

            if ($method === null) {
                throw ValidationException::withMessages([
                    'splits' => trans('payments.method_foreign'),
                ]);
            }

            if (! $method->is_active) {
                throw ValidationException::withMessages([
                    'splits' => trans('payments.method_inactive'),
                ]);
            }

            if (count($splits) > 1 && ! $method->split_eligible) {
                throw ValidationException::withMessages([
                    'splits' => trans('payments.method_not_split_eligible'),
                ]);
            }

            if ($method->requires_reference && empty($split['external_reference'])) {
                throw ValidationException::withMessages([
                    'splits.'.$splitIndex.'.external_reference' => trans('payments.reference_required'),
                ]);
            }

            /** @var CashAccount|null $account */
            $account = CashAccount::query()
                ->where('business_id', $businessId)
                ->where('id', $split['cash_account_id'])
                ->first();

            if ($account === null) {
                throw ValidationException::withMessages([
                    'splits' => trans('payments.account_foreign'),
                ]);
            }

            if ($account->status !== CashAccount::STATUS_ACTIVE) {
                throw ValidationException::withMessages([
                    'splits' => trans('payments.account_not_active'),
                ]);
            }

            if ($method->allowedAccounts()->count() > 0 && ! $method->allowedAccounts()->where('cash_accounts.id', $account->getKey())->exists()) {
                throw ValidationException::withMessages([
                    'splits' => trans('payments.account_not_allowed'),
                ]);
            }

            if ($account->branch_id !== null && $method->branch_ids !== null && ! in_array($account->branch_id, $method->branch_ids, true)) {
                throw ValidationException::withMessages([
                    'splits' => trans('payments.branch_not_allowed'),
                ]);
            }

            if ($account->allowed_methods !== null && ! in_array($method->code, $account->allowed_methods, true)) {
                throw ValidationException::withMessages([
                    'splits' => trans('payments.method_not_allowed_for_account'),
                ]);
            }
        }

        // A credit refund has no splits at all: the whole amount
        // becomes unapplied credit, so there is no sum to check.
        if ($splits !== [] && $sum->compareTo($total) !== 0) {
            throw ValidationException::withMessages([
                'splits' => trans('payments.splits_sum_mismatch'),
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $allocations
     */
    private function guardAllocations(Business $business, ?string $partyType, ?int $partyId, string $currency, array $allocations, BigDecimal $total, CarbonImmutable $paymentDate): void
    {
        $allocatedTotal = BigDecimal::zero();

        foreach ($this->mergedAllocations($allocations) as $allocation) {
            $amount = BigDecimal::of($allocation['allocated_amount']);

            if (! $amount->isPositive()) {
                throw ValidationException::withMessages([
                    'allocations' => trans('payments.allocation_amount_positive'),
                ]);
            }

            $document = AllocatableDocumentRegistry::resolve(
                $business,
                $allocation['allocatable_type'],
                $allocation['allocatable_id'],
            );

            if ($document === null) {
                throw ValidationException::withMessages([
                    'allocations' => trans('payments.document_unknown'),
                ]);
            }

            // F14.2: allocations stay in the DOCUMENT currency; the
            // guard compares in the PAYMENT currency. Same currency
            // as before; cross-currency only when the payment is in
            // the base currency (base <-> foreign). Foreign <->
            // foreign is refused — never converted silently.
            $allocatedTotal = $allocatedTotal->plus(
                $this->allocationInPaymentCurrency($business, $document['currency'], $currency, $amount, $paymentDate)
            );

            if ($document['party_type'] !== $partyType || $document['party_id'] !== $partyId) {
                throw ValidationException::withMessages([
                    'allocations' => trans('payments.allocation_party_mismatch'),
                ]);
            }

            if ($amount->compareTo(BigDecimal::of($document['outstanding'])) > 0) {
                throw ValidationException::withMessages([
                    'allocations' => trans('payments.allocation_above_outstanding'),
                ]);
            }
        }

        if ($allocatedTotal->compareTo($total) > 0) {
            throw ValidationException::withMessages([
                'allocations' => trans('payments.allocations_above_total'),
            ]);
        }
    }

    /**
     * An allocation amount expressed in the payment currency, at
     * the rate in force on the payment date (F14.2). Same currency
     * passes through; a foreign document against a base-currency
     * payment converts at today's rate; anything else (a foreign
     * payment against a differently-foreign document) is refused.
     */
    private function allocationInPaymentCurrency(Business $business, string $documentCurrency, string $paymentCurrency, BigDecimal $amount, CarbonImmutable $paymentDate): BigDecimal
    {
        if ($documentCurrency === $paymentCurrency) {
            return $amount;
        }

        if ($paymentCurrency !== $business->base_currency) {
            throw ValidationException::withMessages([
                'allocations' => trans('payments.allocation_cross_currency_foreign'),
            ]);
        }

        return BigDecimal::of(app(CurrencyConverter::class)->toBase(
            $business,
            $documentCurrency,
            (string) $amount->toScale(4),
            $paymentDate,
        ));
    }

    /**
     * @param  array<int, array<string, mixed>>  $splits
     */
    private function findDuplicateReference(int $businessId, array $splits): bool
    {
        foreach ($splits as $split) {
            $reference = $split['external_reference'] ?? null;

            if ($reference === null || $reference === '') {
                continue;
            }

            $found = Payment::query()
                ->where('business_id', $businessId)
                ->where('status', Payment::STATUS_POSTED)
                ->whereHas('splits', fn ($query) => $query
                    ->where('payment_method_id', $split['payment_method_id'])
                    ->where('external_reference', $reference))
                ->exists();

            if ($found) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<string, mixed>>  $allocations
     * @return array<int, array<string, mixed>>
     */
    /**
     * Resolves the withholding plan for a payment (F13.2), or
     * null when no withholding applies. A payment below the
     * rule's minimum records normally with no deduction; an
     * unsupported combination is refused instead of guessed.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $splits
     * @param  array<int, array<string, mixed>>  $allocations
     * @param  array{rule_id?: int, base_amount?: string|null}|null  $withholding
     * @return array{rule: WithholdingRule, direction: string, base: BigDecimal, withheld: BigDecimal}|null
     */
    private function resolveWithholding(Business $business, array $data, array $splits, array $allocations, BigDecimal $total, string $currency, ?array $withholding, CarbonImmutable $paymentDate): ?array
    {
        if ($withholding === null || ($withholding['rule_id'] ?? null) === null) {
            return null;
        }

        if ($currency !== $business->base_currency) {
            throw ValidationException::withMessages([
                'withholding' => trans('withholding.currency_foreign'),
            ]);
        }

        // F14.2: a base-currency payment that settles a foreign
        // document mixes currencies — the withholding base is
        // ambiguous, so it is refused rather than guessed.
        foreach ($this->mergedAllocations($allocations) as $allocation) {
            $document = AllocatableDocumentRegistry::resolve(
                $business,
                $allocation['allocatable_type'],
                $allocation['allocatable_id'],
            );

            if ($document !== null && $document['currency'] !== $currency) {
                throw ValidationException::withMessages([
                    'withholding' => trans('withholding.cross_currency'),
                ]);
            }
        }

        if (count($splits) !== 1) {
            throw ValidationException::withMessages([
                'withholding' => trans('withholding.single_split_required'),
            ]);
        }

        $direction = match ([$data['payment_type'], $data['party_type'] ?? null]) {
            [Payment::TYPE_PAYMENT, 'supplier'] => WithholdingDeduction::DIRECTION_PAYABLE,
            [Payment::TYPE_RECEIPT, 'customer'] => WithholdingDeduction::DIRECTION_RECEIVABLE,
            default => throw ValidationException::withMessages([
                'withholding' => trans('withholding.direction_unsupported'),
            ]),
        };

        $rule = WithholdingRule::query()
            ->where('business_id', $business->getKey())
            ->where('id', $withholding['rule_id'])
            ->first();

        if ($rule === null || ! $rule->is_active) {
            throw ValidationException::withMessages([
                'withholding' => trans('withholding.rule_unknown'),
            ]);
        }

        $inForce = app(WithholdingRuleResolver::class)->ruleFor($business, $rule->category, $paymentDate);

        if ($inForce === null || (int) $inForce->getKey() !== (int) $rule->getKey()) {
            throw ValidationException::withMessages([
                'withholding' => trans('withholding.rule_not_in_force'),
            ]);
        }

        $calculator = app(WithholdingCalculator::class);
        $base = $calculator->baseFor(
            $business,
            $this->mergedAllocations($allocations),
            $total,
            $withholding['base_amount'] ?? null,
        );
        $withheld = $calculator->withheld($base, $rule);

        // Below the rule's minimum the law does not apply —
        // the payment records normally, with no deduction.
        if ($base->compareTo(BigDecimal::of($rule->minimum_amount)) <= 0 || $withheld->isZero()) {
            return null;
        }

        if ($withheld->compareTo($total) >= 0) {
            throw ValidationException::withMessages([
                'withholding' => trans('withholding.withheld_exceeds_total'),
            ]);
        }

        return ['rule' => $rule, 'direction' => $direction, 'base' => $base, 'withheld' => $withheld];
    }

    /**
     * @param  array<int, array<string, mixed>>  $splits
     * @param  array{rule: WithholdingRule, direction: string, base: BigDecimal, withheld: BigDecimal}|null  $plan
     * @return array<int, array<string, mixed>>
     */
    private function applyWithholdingToSplits(array $splits, ?array $plan): array
    {
        if ($plan === null) {
            return $splits;
        }

        $splits[0]['amount'] = (string) BigDecimal::of($splits[0]['amount'])->minus($plan['withheld'])->toScale(4);

        return $splits;
    }

    /**
     * @param  array<int, array<string, mixed>>  $allocations
     * @return array<int, array<string, mixed>>
     */
    private function mergedAllocations(array $allocations): array
    {
        $merged = [];

        foreach ($allocations as $allocation) {
            $key = $allocation['allocatable_type'].'|'.(string) $allocation['allocatable_id'];

            if (! isset($merged[$key])) {
                $merged[$key] = $allocation;
            } else {
                $merged[$key]['allocated_amount'] = (string) BigDecimal::of($merged[$key]['allocated_amount'])
                    ->plus(BigDecimal::of($allocation['allocated_amount']))
                    ->toScale(4);
            }
        }

        return array_values($merged);
    }
}
