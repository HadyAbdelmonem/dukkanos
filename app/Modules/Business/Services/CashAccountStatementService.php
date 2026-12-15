<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;

/**
 * F9.1: enriches cash-account movement rows with the statement
 * columns the F5.7 ledger did not carry — the source document's
 * date (not just the movement date), the linked invoice's total /
 * paid-so-far / remaining balance, the counterparty name and the
 * employee who recorded the movement.
 *
 * The invoice columns are populated only when the movement's
 * source payment is allocated to exactly one invoice: a payment
 * split across invoices has no single invoice to show, and
 * inventing one would misstate the statement. A transfer or
 * adjustment movement has no invoice at all.
 *
 * Read-only: nothing here posts, moves money or writes.
 */
final class CashAccountStatementService
{
    /**
     * @param  Collection<int, CashAccountMovement>  $movements
     * @return array<int, array<string, mixed>>
     */
    public function enrich(Collection $movements): array
    {
        $paymentIds = $movements
            ->where('source_type', 'payment')
            ->map(fn (CashAccountMovement $movement) => (int) $movement->source_id)
            ->unique()
            ->values()
            ->all();

        $payments = $paymentIds === [] ? collect() : Payment::query()
            ->whereIn('id', $paymentIds)
            ->with(['allocations' => fn ($query) => $query->where('status', PaymentAllocation::STATUS_ACTIVE)])
            ->get()
            ->keyBy('id');

        $counterpartyNames = $this->counterpartyNames($movements);
        $employeeNames = $this->employeeNames($movements);

        return $movements->map(function (CashAccountMovement $movement) use ($payments, $counterpartyNames, $employeeNames): array {
            $invoice = $this->invoiceFor($movement, $payments);

            return [
                'id' => $movement->getKey(),
                'cash_account_id' => $movement->cash_account_id,
                'movement_number' => $movement->movement_number,
                'direction' => $movement->direction,
                'signed_amount' => $movement->signed_amount,
                'currency' => $movement->currency,
                'movement_type' => $movement->movement_type,
                'source_type' => $movement->source_type,
                'source_id' => $movement->source_id,
                'source_number' => $movement->source_number,
                'method_code' => $movement->method?->code,
                'external_reference' => $movement->external_reference,
                'transaction_at' => $movement->transaction_at->toDateTimeString(),
                'posting_status' => $movement->posting_status,
                'source_document_date' => $this->sourceDocumentDate($movement, $payments, $invoice),
                'invoice_number' => $invoice['document_number'] ?? null,
                'invoice_total' => $invoice['total'] ?? null,
                'invoice_paid_so_far' => $invoice['allocated'] ?? null,
                'invoice_remaining' => $invoice['outstanding'] ?? null,
                'counterparty_name' => $counterpartyNames[$movement->counterparty_type.':'.$movement->counterparty_id] ?? null,
                'employee_name' => $employeeNames[$movement->created_by] ?? null,
            ];
        })->all();
    }

    /**
     * The linked invoice for a movement, or null. Only a payment
     * source allocated to exactly one invoice qualifies.
     *
     * @param  Collection<int, Payment>  $payments
     * @return array{total: string, allocated: string, outstanding: string, document_number: string, issued_at: string}|null
     */
    private function invoiceFor(CashAccountMovement $movement, mixed $payments): ?array
    {
        if ($movement->source_type !== 'payment') {
            return null;
        }

        $payment = $payments->get((int) $movement->source_id);

        if ($payment === null || $payment->allocations->count() !== 1) {
            return null;
        }

        /** @var PaymentAllocation $allocation */
        $allocation = $payment->allocations->first();

        $resolved = AllocatableDocumentRegistry::resolve(
            $payment->business,
            $allocation->allocatable_type,
            $allocation->allocatable_id,
        );

        if ($resolved === null) {
            return null;
        }

        return [
            'total' => (string) BigDecimal::of($resolved['total'])->toScale(4),
            'allocated' => (string) BigDecimal::of($resolved['allocated'])->toScale(4),
            'outstanding' => (string) BigDecimal::of($resolved['outstanding'])->toScale(4),
            'document_number' => (string) $resolved['document_number'],
            'issued_at' => (string) $resolved['issued_at'],
        ];
    }

    /**
     * The source document's own date: the linked invoice's issued
     * date when there is one, else the payment's date, else the
     * movement's date (the honest value when the movement itself
     * is the document, e.g. a transfer).
     *
     * @param  Collection<int, Payment>  $payments
     * @param  array{total: string, allocated: string, outstanding: string, document_number: string, issued_at: string}|null  $invoice
     */
    private function sourceDocumentDate(CashAccountMovement $movement, mixed $payments, ?array $invoice): string
    {
        if ($invoice !== null) {
            return $invoice['issued_at'];
        }

        if ($movement->source_type === 'payment') {
            $payment = $payments->get((int) $movement->source_id);

            if ($payment !== null) {
                return $payment->created_at->toDateString();
            }
        }

        if ($movement->source_type === 'sales_invoice') {
            $invoiceModel = SalesInvoice::query()->find($movement->source_id);

            if ($invoiceModel !== null && $invoiceModel->posted_at !== null) {
                return $invoiceModel->posted_at->toDateString();
            }
        }

        if ($movement->source_type === 'purchase_invoice') {
            $invoiceModel = PurchaseInvoice::query()->find($movement->source_id);

            if ($invoiceModel !== null && $invoiceModel->posted_at !== null) {
                return $invoiceModel->posted_at->toDateString();
            }
        }

        return $movement->transaction_at->toDateString();
    }

    /**
     * @param  Collection<int, CashAccountMovement>  $movements
     * @return array<string, string|null>
     */
    private function counterpartyNames(Collection $movements): array
    {
        $names = [];

        $customerIds = $movements->where('counterparty_type', 'customer')->map(fn (CashAccountMovement $m) => $m->counterparty_id)->unique()->values()->all();
        $supplierIds = $movements->where('counterparty_type', 'supplier')->map(fn (CashAccountMovement $m) => $m->counterparty_id)->unique()->values()->all();
        $accountIds = $movements->where('counterparty_type', 'cash_account')->map(fn (CashAccountMovement $m) => $m->counterparty_id)->unique()->values()->all();

        if ($customerIds !== []) {
            foreach (Customer::query()->whereIn('id', $customerIds)->get(['id', 'name']) as $customer) {
                $names['customer:'.$customer->getKey()] = $customer->name;
            }
        }

        if ($supplierIds !== []) {
            foreach (Supplier::query()->whereIn('id', $supplierIds)->get(['id', 'name']) as $supplier) {
                $names['supplier:'.$supplier->getKey()] = $supplier->name;
            }
        }

        if ($accountIds !== []) {
            foreach (CashAccount::query()->whereIn('id', $accountIds)->get(['id', 'name_ar']) as $account) {
                $names['cash_account:'.$account->getKey()] = $account->name_ar;
            }
        }

        return $names;
    }

    /**
     * @param  Collection<int, CashAccountMovement>  $movements
     * @return array<int, string|null>
     */
    private function employeeNames(Collection $movements): array
    {
        $userIds = $movements->map(fn (CashAccountMovement $m) => $m->created_by)->filter()->unique()->values()->all();

        if ($userIds === []) {
            return [];
        }

        return User::query()
            ->whereIn('id', $userIds)
            ->get(['id', 'name'])
            ->mapWithKeys(fn ($user) => [$user->getKey() => $user->name])
            ->all();
    }
}
