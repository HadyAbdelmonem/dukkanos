<?php

declare(strict_types=1);

namespace App\Modules\Consignment\Services;

use App\Modules\Consignment\Models\ConsignmentConsumption;
use App\Modules\Consignment\Models\ConsignmentReceiptLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * The FIFO lot engine (F15.3): consignment stock lives in
 * receipt lines (the lots). A sale consumes the oldest
 * received lots first; a customer return restores the
 * quantities to the lots they were consumed from.
 */
final class ConsignmentLotService
{
    /**
     * Consume a base quantity of a product from the lots of
     * one warehouse, oldest receipt first. Records one
     * ConsignmentConsumption per lot drawn and returns the
     * FIFO-weighted agreed unit cost (scale 4). Refuses when
     * the lots do not cover the quantity.
     *
     * @return array{weighted_cost: string, drawn: array<int, array{lot: ConsignmentReceiptLine, quantity: string, agreed_unit_cost: string}>}
     */
    public function consume(int $businessId, int $warehouseId, int $productId, ?int $variantId, string $baseQuantity, int $salesInvoiceLineId): array
    {
        $needed = BigDecimal::of($baseQuantity);

        if (! $needed->isPositive()) {
            throw ValidationException::withMessages([
                'lines' => trans('consignment.consume_quantity'),
            ]);
        }

        $lots = ConsignmentReceiptLine::query()
            ->join('consignment_receipts', 'consignment_receipts.id', '=', 'consignment_receipt_lines.consignment_receipt_id')
            ->where('consignment_receipts.business_id', $businessId)
            ->where('consignment_receipts.warehouse_id', $warehouseId)
            ->where('consignment_receipts.status', 'received')
            ->where('consignment_receipt_lines.product_id', $productId)
            ->when($variantId !== null, fn ($query) => $query->where('consignment_receipt_lines.variant_id', $variantId))
            ->where('consignment_receipt_lines.quantity_remaining', '>', '0')
            ->orderBy('consignment_receipts.created_at')
            ->orderBy('consignment_receipts.id')
            ->orderBy('consignment_receipt_lines.sort_order')
            ->select('consignment_receipt_lines.*')
            ->lockForUpdate()
            ->get();

        $drawn = [];
        $totalCost = BigDecimal::zero();

        foreach ($lots as $lot) {
            if ($needed->isZero()) {
                break;
            }

            $available = BigDecimal::of($lot->quantity_remaining);
            $take = $available->isLessThan($needed) ? $available : $needed;
            $cost = BigDecimal::of($lot->agreed_unit_cost);

            $lot->update(['quantity_remaining' => (string) $available->minus($take)->toScale(3, RoundingMode::HalfUp)]);

            ConsignmentConsumption::query()->create([
                'sales_invoice_line_id' => $salesInvoiceLineId,
                'consignment_receipt_line_id' => (int) $lot->getKey(),
                'quantity' => (string) $take->toScale(3, RoundingMode::HalfUp),
                'agreed_unit_cost' => (string) $cost->toScale(4, RoundingMode::HalfUp),
            ]);

            $drawn[] = [
                'lot' => $lot,
                'quantity' => (string) $take->toScale(3, RoundingMode::HalfUp),
                'agreed_unit_cost' => (string) $cost->toScale(4, RoundingMode::HalfUp),
            ];

            $totalCost = $totalCost->plus($take->multipliedBy($cost));
            $needed = $needed->minus($take);
        }

        if ($needed->isPositive()) {
            throw ValidationException::withMessages([
                'lines' => trans('consignment.lots_insufficient'),
            ]);
        }

        $weighted = $totalCost->dividedBy(BigDecimal::of($baseQuantity), 4, RoundingMode::HalfUp);

        return [
            'weighted_cost' => (string) $weighted->toScale(4, RoundingMode::HalfUp),
            'drawn' => $drawn,
        ];
    }

    /**
     * Restore a returned base quantity to the lots it was
     * consumed from, in consumption order (oldest draw
     * first). Used by the customer-return path (D5).
     * Returns the allocation per lot id, so the caller can
     * reverse the payable lot by lot.
     *
     * @return array<int, string> lot id => restored quantity
     */
    public function restore(int $salesInvoiceLineId, string $baseQuantity): array
    {
        $remaining = BigDecimal::of($baseQuantity);
        $allocation = [];

        $consumptions = ConsignmentConsumption::query()
            ->where('sales_invoice_line_id', $salesInvoiceLineId)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($consumptions as $consumption) {
            if ($remaining->isZero()) {
                break;
            }

            $consumed = BigDecimal::of($consumption->quantity);
            $give = $consumed->isLessThan($remaining) ? $consumed : $remaining;

            $lot = ConsignmentReceiptLine::query()->lockForUpdate()->findOrFail((int) $consumption->consignment_receipt_line_id);

            $lot->update(['quantity_remaining' => (string) BigDecimal::of($lot->quantity_remaining)->plus($give)->toScale(3, RoundingMode::HalfUp)]);

            $allocation[(int) $lot->getKey()] = (string) $give->toScale(3, RoundingMode::HalfUp);

            $remaining = $remaining->minus($give);
        }

        return $allocation;
    }
}
