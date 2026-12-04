<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Sales\Models\SalesInvoice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Registers the `sales_invoice`
 * allocatable document (F8.2): the F5.6
 * payment engine allocates customer
 * receipts against posted sales invoices,
 * and the F5.9 statement + aging list them
 * for a customer. Only POSTED invoices are
 * allocatable — a draft has no receivable
 * yet. A sales invoice has no due date, so
 * `due_at` is null (due on its issue date
 * per the registry contract). The reported
 * `total` is net of POSTED sales returns
 * (F8.9): the registry computes outstanding
 * = total − allocated, so the net total is
 * what keeps the allocation guard honest.
 */
final class RegisterSalesInvoiceAllocatable
{
    public function register(): void
    {
        AllocatableDocumentRegistry::register('sales_invoice', function (Business $business, string|int $id): ?array {
            $invoice = SalesInvoice::query()
                ->where('business_id', $business->getKey())
                ->where('status', SalesInvoice::STATUS_POSTED)
                ->find($id);

            if ($invoice === null) {
                return null;
            }

            return [
                'total' => BigDecimal::of($invoice->totalNetOfReturns())
                    ->toScale(4, RoundingMode::HalfUp)
                    ->__toString(),
                'currency' => $invoice->currency,
                'party_id' => (int) $invoice->customer_id,
                'party_type' => 'customer',
                'document_number' => $invoice->document_number,
                'issued_at' => $invoice->posted_at !== null ? $invoice->posted_at->toDateString() : $invoice->created_at->toDateString(),
                'due_at' => null,
            ];
        });

        AllocatableDocumentRegistry::registerLister('sales_invoice', function (Business $business, string $partyType, int $partyId): array {
            if ($partyType !== 'customer') {
                return [];
            }

            return SalesInvoice::query()
                ->where('business_id', $business->getKey())
                ->where('customer_id', $partyId)
                ->where('status', SalesInvoice::STATUS_POSTED)
                ->orderBy('posted_at')
                ->orderBy('id')
                ->get()
                ->map(fn (SalesInvoice $invoice): array => [
                    'type' => 'sales_invoice',
                    'id' => $invoice->getKey(),
                    'document_number' => $invoice->document_number,
                    'total' => BigDecimal::of($invoice->totalNetOfReturns())
                        ->toScale(4, RoundingMode::HalfUp)
                        ->__toString(),
                    'currency' => $invoice->currency,
                    'issued_at' => $invoice->posted_at !== null ? $invoice->posted_at->toDateString() : $invoice->created_at->toDateString(),
                    'due_at' => null,
                ])
                ->all();
        });
    }
}
