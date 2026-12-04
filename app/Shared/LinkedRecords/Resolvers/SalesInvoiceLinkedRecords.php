<?php

declare(strict_types=1);

namespace App\Shared\LinkedRecords\Resolvers;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Shared\LinkedRecords\LinkedRecords;
use Illuminate\Support\Facades\Gate;

/**
 * The sales invoice's linked records
 * (F8.2, E8.5): its journal entry, the
 * receipts allocated to it, the stock
 * movements it issued, and its customer.
 * The invoice detail's Payments and
 * Cash/Account Movements tabs are built
 * from the same links.
 */
final class SalesInvoiceLinkedRecords
{
    /** @return array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null, links: list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}>}|null */
    public static function resolve(Business $business, User $user, int|string $id): ?array
    {
        $invoice = SalesInvoice::query()->where('business_id', $business->getKey())->find($id);

        if ($invoice === null) {
            return null;
        }

        if (! Gate::forUser($user)->allows('view', [SalesInvoice::class, $business, $invoice])) {
            return null;
        }

        $links = [];

        $entry = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'sales_invoice')
            ->where('source_id', $invoice->getKey())
            ->first();

        if ($entry !== null) {
            if (Gate::forUser($user)->allows('view', [JournalEntry::class, $business])) {
                $links[] = LinkedRecords::link(
                    'journal_entry', $entry->getKey(),
                    trans('linked_records.journal_entry'), $entry->document_number,
                    $entry->status,
                    route('businesses.accounting.journals.show', [$business, $entry]),
                );
            } else {
                $links[] = LinkedRecords::restricted(
                    'journal_entry', $entry->getKey(),
                    trans('linked_records.journal_entry'), $entry->document_number,
                );
            }
        }

        $allocationIds = PaymentAllocation::query()
            ->where('allocatable_type', 'sales_invoice')
            ->where('allocatable_id', (string) $invoice->getKey())
            ->where('status', 'active')
            ->pluck('payment_id');

        $payments = Payment::query()
            ->where('business_id', $business->getKey())
            ->whereIn('id', $allocationIds)
            ->orderBy('id')
            ->get();

        foreach ($payments as $payment) {
            if (Gate::forUser($user)->allows('view', [Payment::class, $business, $payment])) {
                $links[] = LinkedRecords::link(
                    'payment', $payment->getKey(),
                    trans('linked_records.payment'), $payment->document_number ?? null,
                    $payment->status,
                    route('businesses.payments.show', [$business, $payment]),
                    (string) $payment->total_amount,
                );
            } else {
                $links[] = LinkedRecords::restricted(
                    'payment', $payment->getKey(),
                    trans('linked_records.payment'), $payment->document_number ?? null,
                );
            }
        }

        $movements = StockMovement::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'sales_invoice')
            ->where('source_id', $invoice->getKey())
            ->orderBy('id')
            ->get();

        foreach ($movements as $movement) {
            $links[] = LinkedRecords::link(
                'stock_movement', $movement->getKey(),
                trans('linked_records.stock_movement'), $movement->source_number,
                $movement->movement_type,
                route('businesses.linked-records.show', [$business, 'stock_movement', $movement->getKey()]),
            );
        }

        $accountMovements = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'payment')
            ->whereIn('source_id', $allocationIds)
            ->orderBy('id')
            ->get();

        foreach ($accountMovements as $movement) {
            $links[] = LinkedRecords::link(
                'cash_account_movement', $movement->getKey(),
                trans('linked_records.cash_account_movement'), null,
                $movement->movement_type,
                route('businesses.linked-records.show', [$business, 'cash_account_movement', $movement->getKey()]),
                (string) $movement->signed_amount,
            );
        }

        $customer = $invoice->customer;

        if ($customer !== null) {
            $links[] = LinkedRecords::link(
                'customer', $customer->getKey(),
                trans('linked_records.customer'), $customer->code,
                $customer->status,
                route('businesses.parties.customers.show', [$business, $customer]),
            );
        }

        return [
            'type' => 'sales_invoice',
            'id' => $invoice->getKey(),
            'label' => trans('linked_records.sales_invoice'),
            'number' => $invoice->document_number,
            'status' => $invoice->status,
            'url' => route('businesses.sales.invoices.show', [$business, $invoice]),
            'amount' => (string) $invoice->total_amount,
            'links' => $links,
        ];
    }
}
