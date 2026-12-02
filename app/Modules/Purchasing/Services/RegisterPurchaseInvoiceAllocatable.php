<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Registers the `purchase_invoice`
 * allocatable document (F7.4): the F5.6
 * payment engine allocates supplier
 * payments against posted purchase
 * invoices, and the F5.9 statement +
 * aging list them for a supplier. Only
 * POSTED invoices are allocatable — a
 * draft has no payable yet. A purchase
 * invoice has no due date, so `due_at`
 * is null (due on its issue date per the
 * registry contract).
 */
final class RegisterPurchaseInvoiceAllocatable
{
    public function register(): void
    {
        AllocatableDocumentRegistry::register('purchase_invoice', function (Business $business, string|int $id): ?array {
            $invoice = PurchaseInvoice::query()
                ->where('business_id', $business->getKey())
                ->where('status', PurchaseInvoice::STATUS_POSTED)
                ->find($id);

            if ($invoice === null) {
                return null;
            }

            // The total is net of posted returns
            // (F7.5) and supplier credit notes
            // (F7.7): the payable is reduced by
            // what was sent back and what was
            // credited.
            $total = BigDecimal::of($invoice->total_amount)
                ->minus(BigDecimal::of($invoice->returnedAmount()))
                ->minus(BigDecimal::of($invoice->creditedAmount()))
                ->toScale(4, RoundingMode::HalfUp);

            return [
                'total' => $total->__toString(),
                'currency' => $invoice->currency,
                'party_id' => (int) $invoice->supplier_id,
                'party_type' => 'supplier',
                'document_number' => $invoice->document_number,
                'issued_at' => $invoice->posted_at !== null ? $invoice->posted_at->toDateString() : $invoice->created_at->toDateString(),
                'due_at' => null,
            ];
        });

        AllocatableDocumentRegistry::registerLister('purchase_invoice', function (Business $business, string $partyType, int $partyId): array {
            if ($partyType !== 'supplier') {
                return [];
            }

            return PurchaseInvoice::query()
                ->where('business_id', $business->getKey())
                ->where('supplier_id', $partyId)
                ->where('status', PurchaseInvoice::STATUS_POSTED)
                ->orderBy('posted_at')
                ->orderBy('id')
                ->get()
                ->map(fn (PurchaseInvoice $invoice): array => [
                    'type' => 'purchase_invoice',
                    'id' => $invoice->getKey(),
                    'document_number' => $invoice->document_number,
                    'total' => BigDecimal::of($invoice->total_amount)
                        ->minus(BigDecimal::of($invoice->returnedAmount()))
                        ->minus(BigDecimal::of($invoice->creditedAmount()))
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
