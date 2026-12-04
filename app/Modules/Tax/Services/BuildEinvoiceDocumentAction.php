<?php

declare(strict_types=1);

namespace App\Modules\Tax\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Tax\Models\EinvoiceConnection;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Builds the ETA v1.0 JSON document from a posted sales
 * invoice or sales return (F13.4).
 *
 * - The seller block comes from the connection (TIN, ETA
 *   branch id) and the business name.
 * - The buyer block carries the customer's TIN for B2B; a
 *   customer without a TIN is a B2C buyer (an anonymised
 *   buyer block, the e-receipt channel).
 * - Every line needs an `itemCode` — the product's barcode
 *   (the GS1 GTIN). A line whose product has no barcode
 *   **refuses the build** (never guessed).
 * - The tax breakdown comes from the invoice's own tax
 *   (the F3.9 engine): the rate in force and the per-line
 *   tax amounts. The totals are the invoice's totals.
 * - No payment method or reference details are carried:
 *   the ETA document schema does not support them.
 */
final class BuildEinvoiceDocumentAction
{
    /**
     * @return array{document_type: string, document_id: int, channel: string, payload: array<string, mixed>}
     */
    public function build(Business $business, EinvoiceConnection $connection, SalesInvoice|SalesReturn $document): array
    {
        $isReturn = $document instanceof SalesReturn;

        if ($isReturn) {
            $invoice = SalesInvoice::query()
                ->where('business_id', $business->getKey())
                ->findOrFail($document->sales_invoice_id);
            $customer = $invoice->customer;
            $lines = $document->lines()->with('product')->get();
            $total = BigDecimal::of($document->total_amount);
            $taxTotal = BigDecimal::of($document->tax_amount);
            $date = $document->created_at !== null ? CarbonImmutable::instance($document->created_at) : CarbonImmutable::now();
        } else {
            $invoice = $document;
            $customer = $invoice->customer;
            $lines = $invoice->lines()->with('product')->get();
            $total = BigDecimal::of($invoice->total_amount);
            $taxTotal = BigDecimal::of($invoice->tax_amount);
            $date = $invoice->posted_at !== null ? CarbonImmutable::instance($invoice->posted_at) : CarbonImmutable::now();
        }

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages([
                'einvoice' => trans('einvoice.document_has_no_lines'),
            ]);
        }

        $channel = $customer->tax_id !== null && $customer->tax_id !== ''
            ? 'b2b'
            : 'b2c';

        $items = [];
        $taxRate = null;

        foreach ($lines as $line) {
            $product = $line->product;

            if ($product === null || $product->barcode === null || $product->barcode === '') {
                throw ValidationException::withMessages([
                    'einvoice' => trans('einvoice.line_has_no_item_code'),
                ]);
            }

            $lineTotal = BigDecimal::of($line->line_total);
            $lineTax = BigDecimal::of($line->tax_amount);
            $lineNet = $lineTotal->minus($lineTax);

            // A sales return line carries no unit price — it
            // is recovered from its net and quantity.
            $unitPrice = isset($line->unit_price)
                ? BigDecimal::of($line->unit_price)
                : $lineNet->dividedBy(BigDecimal::of($line->unit_quantity), 4, RoundingMode::HalfUp);

            // The line rate is recovered from its net and tax
            // (the invoice's tax engine stored both).
            if ($taxRate === null && ! $lineNet->isZero()) {
                $taxRate = $lineTax->dividedBy($lineNet, 4, RoundingMode::HalfUp)->multipliedBy('100');
            }

            $items[] = [
                'itemCode' => $product->barcode,
                'description' => $product->name_en !== '' ? $product->name_en : $product->name_ar,
                'quantity' => (string) BigDecimal::of($line->unit_quantity)->toScale(3),
                'unitPrice' => (string) $unitPrice->toScale(4),
                'netAmount' => (string) $lineNet->toScale(4),
                'taxAmount' => (string) $lineTax->toScale(4),
                'totalAmount' => (string) $lineTotal->toScale(4),
            ];
        }

        $netTotal = $total->minus($taxTotal);

        $payload = [
            'documentType' => $isReturn ? 'credit_note' : 'invoice',
            'documentNumber' => $document->document_number,
            'issueDate' => $date->format('Y-m-d'),
            'channel' => $channel,
            'seller' => [
                'tin' => $connection->seller_tin,
                'name' => $business->name,
                'branchId' => $connection->branch_id,
            ],
            'buyer' => $channel === 'b2b'
                ? [
                    'tin' => (string) $customer->tax_id,
                    'name' => $customer->name,
                ]
                : [
                    'tin' => null,
                    'name' => 'walk-in customer',
                ],
            'lines' => $items,
            'totals' => [
                'netAmount' => (string) $netTotal->toScale(4),
                'taxAmount' => (string) $taxTotal->toScale(4),
                'totalAmount' => (string) $total->toScale(4),
            ],
            'taxRate' => $taxRate !== null ? (string) $taxRate->toScale(2) : '0.00',
            'currency' => $invoice->currency,
        ];

        return [
            'document_type' => $isReturn ? 'sales_return' : 'sales_invoice',
            'document_id' => (int) $document->getKey(),
            'channel' => $channel,
            'payload' => $payload,
        ];
    }
}
