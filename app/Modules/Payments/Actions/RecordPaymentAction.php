<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Actions\Action;
use App\Modules\Business\Actions\RecordCashMovementAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer as PartyCustomer;
use App\Modules\Parties\Models\Supplier as PartySupplier;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Services\PaymentPostingService;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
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
 * @param  array{payment_type: string, party_type?: string|null, party_id?: int|null, branch_id?: int|null, total_amount: string, currency?: string, notes?: string|null, refunds_payment_id?: int|null}  $data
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
        $businessId = (int) $business->getKey();

        $hash = self::requestHash($businessId, $data, $splits, $allocations);

        $existing = Payment::query()
            ->where('business_id', $businessId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $this->resolveExisting($existing, $hash);
        }

        try {
            return DB::transaction(function () use ($business, $businessId, $data, $splits, $allocations, $idempotencyKey, $hash, $actor): Payment {
                return $this->create($business, $businessId, $data, $splits, $allocations, $idempotencyKey, $hash, $actor);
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
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $splits
     * @param  array<int, array<string, mixed>>  $allocations
     */
    public static function requestHash(int $businessId, array $data, array $splits, array $allocations): string
    {
        $canonical = [
            'business_id' => $businessId,
            'payment_type' => $data['payment_type'],
            'party_type' => $data['party_type'] ?? null,
            'party_id' => $data['party_id'] ?? null,
            'branch_id' => $data['branch_id'] ?? null,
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
    private function create(Business $business, int $businessId, array $data, array $splits, array $allocations, string $idempotencyKey, string $hash, User $actor): Payment
    {
        $total = BigDecimal::of($data['total_amount']);

        if (! $total->isPositive()) {
            throw ValidationException::withMessages([
                'total_amount' => trans('payments.total_positive'),
            ]);
        }

        $currency = $data['currency'] ?? $business->base_currency;
        $partyType = $data['party_type'] ?? null;
        $partyId = $data['party_id'] ?? null;

        $this->guardParty($businessId, $partyType, $partyId);
        $this->guardSplits($businessId, $data, $splits, $total);
        $this->guardAllocations($business, $partyType, $partyId, $currency, $allocations, $total);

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
            'payment_type' => $data['payment_type'],
            'party_id' => $partyId,
            'party_type' => $partyType,
            'total_amount' => (string) $total->toScale(4),
            'currency' => $currency,
            'exchange_rate' => '1.00000000',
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

        app(PaymentPostingService::class)->postForPayment($business, $payment, $actor, CarbonImmutable::now());

        // The ledger half (F5.7): one movement per split, in the same
        // transaction. A credit refund has no splits, so it writes no
        // movement (E5.7 — no fake cash outflow). The type reflects
        // the payment's purpose: a receipt with allocations is a
        // collection, one without is an advance.
        $this->recordMovements($business, $payment, $actor);

        AuditLogger::record('payments.recorded', $payment, [
            'document_number' => $documentNumber,
            'payment_type' => $data['payment_type'],
            'total_amount' => (string) $total->toScale(4),
        ], $actor, $businessId);

        return $payment;
    }

    private function recordMovements(Business $business, Payment $payment, User $actor): void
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

        foreach ($splits as $split) {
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
                    'splits' => trans('payments.reference_required'),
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
    private function guardAllocations(Business $business, ?string $partyType, ?int $partyId, string $currency, array $allocations, BigDecimal $total): void
    {
        $allocatedTotal = BigDecimal::zero();

        foreach ($this->mergedAllocations($allocations) as $allocation) {
            $amount = BigDecimal::of($allocation['allocated_amount']);

            if (! $amount->isPositive()) {
                throw ValidationException::withMessages([
                    'allocations' => trans('payments.allocation_amount_positive'),
                ]);
            }

            $allocatedTotal = $allocatedTotal->plus($amount);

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

            if ($document['currency'] !== $currency) {
                throw ValidationException::withMessages([
                    'allocations' => trans('payments.allocation_currency_mismatch'),
                ]);
            }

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
