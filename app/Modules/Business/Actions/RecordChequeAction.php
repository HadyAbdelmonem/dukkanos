<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\Cheque;
use App\Modules\Business\Models\ChequeAllocation;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records a cheque (F9.5, E9.8) — received from a customer or
 * issued to a supplier. The record IS the posting: the journal
 * lands in the same transaction as the row, so a cheque never
 * exists without its posting. A received cheque posts Dr
 * cheques under collection 1430 / Cr receivables and settles
 * the customer's invoice at once, like a receipt; an issued
 * cheque posts Dr payables / Cr cheques payable 2300 and
 * settles the supplier's invoice at once. Allocations are
 * capped per invoice at the outstanding amount and in total
 * at the cheque amount.
 *
 * @param array{
 *   direction: string,
 *   customer_id?: int|null,
 *   supplier_id?: int|null,
 *   branch_id?: int|null,
 *   bank_name: string,
 *   cheque_number: string,
 *   amount: string,
 *   received_at?: string|null,
 *   issued_at?: string|null,
 *   due_date: string,
 *   issued_from_account_id?: int|null,
 *   allocations?: array<int, array{invoice_id: int, amount: string}>,
 *   notes?: string|null
 * } $data
 */
final class RecordChequeAction extends Action
{
    protected function handle(mixed ...$args): Cheque
    {
        /** @var Business $business */
        /** @var array{direction: string, customer_id?: int|null, supplier_id?: int|null, branch_id?: int|null, bank_name: string, cheque_number: string, amount: string, received_at?: string|null, issued_at?: string|null, due_date: string, issued_from_account_id?: int|null, allocations?: array<int, array{invoice_id: int, amount: string}>, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();
        $direction = (string) $data['direction'];

        if (! in_array($direction, Cheque::DIRECTIONS, true)) {
            throw ValidationException::withMessages([
                'direction' => trans('cheques.direction_invalid'),
            ]);
        }

        $isReceived = $direction === Cheque::DIRECTION_RECEIVED;

        $customer = null;
        $supplier = null;
        $issuedFromAccount = null;

        if ($isReceived) {
            $customer = Customer::query()
                ->where('business_id', $businessId)
                ->where('id', (int) ($data['customer_id'] ?? 0))
                ->first();

            if ($customer === null) {
                throw ValidationException::withMessages([
                    'customer_id' => trans('cheques.customer_foreign'),
                ]);
            }
        } else {
            $supplier = Supplier::query()
                ->where('business_id', $businessId)
                ->where('id', (int) ($data['supplier_id'] ?? 0))
                ->first();

            if ($supplier === null) {
                throw ValidationException::withMessages([
                    'supplier_id' => trans('cheques.supplier_foreign'),
                ]);
            }

            $issuedFromAccount = CashAccount::query()
                ->where('business_id', $businessId)
                ->where('id', (int) ($data['issued_from_account_id'] ?? 0))
                ->first();

            if ($issuedFromAccount === null) {
                throw ValidationException::withMessages([
                    'issued_from_account_id' => trans('cheques.issued_from_account_foreign'),
                ]);
            }

            if ($issuedFromAccount->type !== CashAccount::TYPE_BANK
                || $issuedFromAccount->status !== CashAccount::STATUS_ACTIVE
                || $issuedFromAccount->currency !== $business->base_currency
            ) {
                throw ValidationException::withMessages([
                    'issued_from_account_id' => trans('cheques.issued_from_account_invalid'),
                ]);
            }
        }

        $branchId = $data['branch_id'] ?? null;

        if ($branchId !== null && ! $business->branches()->where('id', (int) $branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => trans('cheques.branch_foreign'),
            ]);
        }

        $amount = BigDecimal::of((string) $data['amount']);

        if (! $amount->isPositive()) {
            throw ValidationException::withMessages([
                'amount' => trans('cheques.amount_positive'),
            ]);
        }

        $today = CarbonImmutable::now($business->timezone)->toDateString();
        $eventDate = CarbonImmutable::parse((string) ($isReceived ? ($data['received_at'] ?? $today) : ($data['issued_at'] ?? $today)))->startOfDay();

        if ($eventDate->toDateString() > $today) {
            throw ValidationException::withMessages([
                $isReceived ? 'received_at' : 'issued_at' => trans('cheques.event_future'),
            ]);
        }

        $dueDate = CarbonImmutable::parse((string) $data['due_date'])->startOfDay();

        $bankName = trim((string) $data['bank_name']);
        $chequeNumber = trim((string) $data['cheque_number']);

        if ($bankName === '' || $chequeNumber === '') {
            throw ValidationException::withMessages([
                'cheque_number' => trans('cheques.bank_and_number_required'),
            ]);
        }

        $duplicate = Cheque::query()
            ->where('business_id', $businessId)
            ->where('direction', $direction)
            ->where('bank_name', $bankName)
            ->where('cheque_number', $chequeNumber)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'cheque_number' => trans('cheques.duplicate_number'),
            ]);
        }

        $allocations = $this->resolveAllocations(
            $business, $isReceived, $customer, $supplier, $data['allocations'] ?? [], $amount,
        );

        return DB::transaction(function () use ($business, $businessId, $direction, $isReceived, $customer, $supplier, $issuedFromAccount, $branchId, $amount, $eventDate, $dueDate, $bankName, $chequeNumber, $allocations, $data, $actor): Cheque {
            $cheque = Cheque::create([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'direction' => $direction,
                'customer_id' => $customer?->getKey(),
                'supplier_id' => $supplier?->getKey(),
                'issued_from_account_id' => $issuedFromAccount?->getKey(),
                'bank_name' => $bankName,
                'cheque_number' => $chequeNumber,
                'document_number' => app(DocumentNumberService::class)->next(
                    $businessId, null, 'cheque_'.$direction, Cheque::NUMBER_PREFIXES[$direction],
                ),
                'amount' => (string) $amount->toScale(4),
                'currency' => $business->base_currency,
                'status' => $isReceived ? Cheque::STATUS_IN_HAND : Cheque::STATUS_ISSUED,
                'received_at' => $isReceived ? $eventDate->toDateString() : null,
                'issued_at' => $isReceived ? null : $eventDate->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->getKey(),
            ]);

            foreach ($allocations as $allocation) {
                $cheque->allocations()->create([
                    'allocatable_type' => $allocation['type'],
                    'allocatable_id' => (string) $allocation['invoice_id'],
                    'allocated_amount' => (string) $allocation['amount']->toScale(4),
                    'status' => ChequeAllocation::STATUS_ACTIVE,
                ]);
            }

            $journal = app(MatrixPostingService::class)->post(
                $business,
                $isReceived ? 'cheque_received' : 'cheque_issued',
                null, null,
                (string) $amount->toScale(4), $business->base_currency, '1', $eventDate,
                'cheque', (int) $cheque->getKey(),
                $cheque->document_number, $actor, $cheque->branch_id,
            );

            $cheque->update(['receipt_journal_entry_id' => $journal->getKey()]);

            AuditLogger::record('cheques.created', $cheque->fresh(), [
                'document_number' => $cheque->document_number,
                'direction' => $direction,
                'amount' => (string) $amount->toScale(4),
                'bank_name' => $bankName,
                'cheque_number' => $chequeNumber,
            ], $actor, $businessId);

            return $cheque->fresh();
        });
    }

    /**
     * Validates the allocations: each invoice belongs to the
     * party, is POSTED, and the allocated amount does not
     * exceed its outstanding; the total does not exceed the
     * cheque amount. An unallocated remainder is allowed.
     *
     * @param  array<int, array{invoice_id: int, amount: string}>  $requested
     * @return array<int, array{type: string, invoice_id: int, amount: BigDecimal}>
     */
    private function resolveAllocations(Business $business, bool $isReceived, ?Customer $customer, ?Supplier $supplier, array $requested, BigDecimal $chequeAmount): array
    {
        $resolved = [];
        $total = BigDecimal::zero();

        foreach ($requested as $allocation) {
            $invoiceId = (int) $allocation['invoice_id'];
            $allocated = BigDecimal::of((string) $allocation['amount']);

            if (! $allocated->isPositive()) {
                throw ValidationException::withMessages([
                    'allocations' => trans('cheques.allocation_amount_positive'),
                ]);
            }

            if ($isReceived) {
                $invoice = SalesInvoice::query()
                    ->where('business_id', (int) $business->getKey())
                    ->where('id', $invoiceId)
                    ->first();

                if ($invoice === null || (int) $invoice->customer_id !== (int) $customer->getKey()) {
                    throw ValidationException::withMessages([
                        'allocations' => trans('cheques.allocation_invoice_foreign'),
                    ]);
                }

                $type = 'sales_invoice';
            } else {
                $invoice = PurchaseInvoice::query()
                    ->where('business_id', (int) $business->getKey())
                    ->where('id', $invoiceId)
                    ->first();

                if ($invoice === null || (int) $invoice->supplier_id !== (int) $supplier->getKey()) {
                    throw ValidationException::withMessages([
                        'allocations' => trans('cheques.allocation_invoice_foreign'),
                    ]);
                }

                $type = 'purchase_invoice';
            }

            $expectedStatus = $isReceived ? SalesInvoice::STATUS_POSTED : PurchaseInvoice::STATUS_POSTED;

            if ($invoice->status !== $expectedStatus) {
                throw ValidationException::withMessages([
                    'allocations' => trans('cheques.allocation_invoice_not_posted'),
                ]);
            }

            if ($allocated->isGreaterThan(BigDecimal::of($invoice->outstandingAmount()))) {
                throw ValidationException::withMessages([
                    'allocations' => trans('cheques.allocation_exceeds_outstanding'),
                ]);
            }

            $total = $total->plus($allocated);
            $resolved[] = ['type' => $type, 'invoice_id' => $invoiceId, 'amount' => $allocated];
        }

        if ($total->isGreaterThan($chequeAmount)) {
            throw ValidationException::withMessages([
                'allocations' => trans('cheques.allocation_exceeds_cheque'),
            ]);
        }

        return $resolved;
    }
}
