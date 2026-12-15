<?php

declare(strict_types=1);

namespace App\Modules\LandedCost\Services;

use App\Modules\LandedCost\Models\LandedCostDocument;
use App\Modules\Purchasing\Models\PurchaseReceiptLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * The landed-cost allocation math (F14.5). Pure — no database:
 * given the receipt lines, the document total, the method and
 * the live on-hand per stock key, it returns one allocation
 * row per line.
 *
 * Bases (all in base currency / base units): value = the line's
 * base value (unit_cost × base_quantity × the linked invoice's
 * rate — 1 for standalone receipts, whose lines are base
 * already); quantity = base_quantity; weight = the product's
 * weight_kg × base_quantity; volume = the product's volume_m3
 * × base_quantity.
 *
 * The last line with a non-zero basis absorbs the rounding
 * remainder, so the allocated amounts sum exactly to the
 * document total. The inventory/COGS split is explicit: the
 * remaining quantity is the line's pro-rata share of the live
 * on-hand for its (warehouse, product, variant) group, the
 * sold quantity is the rest, and the inventory portion is the
 * allocated amount × remaining / received.
 */
final class LandedCostAllocator
{
    /**
     * @param  list<PurchaseReceiptLine>  $lines  Lines with `receipt.invoice` and `product` loaded.
     * @param  array<string, string>  $onHandByKey  "warehouseId:productId:variantId" => on-hand (base units).
     * @return list<array{receipt_line: PurchaseReceiptLine, basis_value: string, allocated_amount: string, inventory_amount: string, cogs_amount: string, received_quantity: string, remaining_quantity: string, sold_quantity: string, on_hand_at_posting: string}>
     */
    public function allocate(array $lines, string $total, string $method, array $onHandByKey): array
    {
        $totalAmount = BigDecimal::of($total);

        $bases = [];
        $totalBasis = BigDecimal::zero();

        foreach ($lines as $line) {
            $basis = $this->basisFor($line, $method);
            $bases[] = $basis;
            $totalBasis = $totalBasis->plus($basis);
        }

        if ($totalBasis->isZero()) {
            throw ValidationException::withMessages([
                'allocation_method' => trans('landed_cost.zero_basis'),
            ]);
        }

        // The last line with a non-zero basis absorbs the
        // rounding remainder.
        $remainderIndex = null;
        foreach (array_reverse(array_keys($bases), true) as $index) {
            if ($bases[$index]->isPositive()) {
                $remainderIndex = $index;

                break;
            }
        }

        $allocated = [];
        $allocatedSoFar = BigDecimal::zero();

        foreach ($lines as $index => $line) {
            if ($index === $remainderIndex) {
                $amount = $totalAmount->minus($allocatedSoFar);
            } else {
                $amount = $totalAmount
                    ->multipliedBy($bases[$index])
                    ->dividedBy($totalBasis, 4, RoundingMode::HalfUp);
                $allocatedSoFar = $allocatedSoFar->plus($amount);
            }

            $allocated[] = $amount;
        }

        // The live on-hand per (warehouse, product, variant)
        // group, and each group's total received quantity.
        $groupReceived = [];
        foreach ($lines as $line) {
            $key = $this->stockKey($line);
            $groupReceived[$key] = ($groupReceived[$key] ?? BigDecimal::zero())
                ->plus(BigDecimal::of((string) $line->base_quantity));
        }

        $rows = [];

        foreach ($lines as $index => $line) {
            $key = $this->stockKey($line);
            $received = BigDecimal::of((string) $line->base_quantity);
            $onHand = BigDecimal::of($onHandByKey[$key] ?? '0.000');

            $remaining = $received->isZero()
                ? BigDecimal::zero()
                : $onHand->multipliedBy($received)
                    ->dividedBy($groupReceived[$key], 3, RoundingMode::HalfUp);

            if ($remaining->compareTo($received) > 0) {
                $remaining = $received;
            }

            $sold = $received->minus($remaining);

            $inventory = $received->isZero()
                ? BigDecimal::zero()
                : $allocated[$index]->multipliedBy($remaining)
                    ->dividedBy($received, 4, RoundingMode::HalfUp);

            $rows[] = [
                'receipt_line' => $line,
                'basis_value' => (string) $bases[$index]->toScale(4, RoundingMode::HalfUp),
                'allocated_amount' => (string) $allocated[$index]->toScale(4, RoundingMode::HalfUp),
                'inventory_amount' => (string) $inventory->toScale(4, RoundingMode::HalfUp),
                'cogs_amount' => (string) $allocated[$index]->minus($inventory)->toScale(4, RoundingMode::HalfUp),
                'received_quantity' => (string) $received->toScale(3, RoundingMode::HalfUp),
                'remaining_quantity' => (string) $remaining->toScale(3, RoundingMode::HalfUp),
                'sold_quantity' => (string) $sold->toScale(3, RoundingMode::HalfUp),
                'on_hand_at_posting' => (string) $onHand->toScale(3, RoundingMode::HalfUp),
            ];
        }

        return $rows;
    }

    private function basisFor(PurchaseReceiptLine $line, string $method): BigDecimal
    {
        $baseQuantity = BigDecimal::of((string) $line->base_quantity);

        return match ($method) {
            LandedCostDocument::METHOD_QUANTITY => $baseQuantity,
            LandedCostDocument::METHOD_WEIGHT => $baseQuantity->multipliedBy(BigDecimal::of((string) $line->product->weight_kg)),
            LandedCostDocument::METHOD_VOLUME => $baseQuantity->multipliedBy(BigDecimal::of((string) $line->product->volume_m3)),
            default => $this->valueBasis($line),
        };
    }

    private function valueBasis(PurchaseReceiptLine $line): BigDecimal
    {
        $rate = $line->receipt->invoice !== null
            ? (string) $line->receipt->invoice->exchange_rate
            : '1';

        return BigDecimal::of((string) $line->unit_cost)
            ->multipliedBy(BigDecimal::of((string) $line->base_quantity))
            ->multipliedBy(BigDecimal::of($rate));
    }

    private function stockKey(PurchaseReceiptLine $line): string
    {
        return $line->receipt->warehouse_id.':'.$line->product_id.':'.($line->variant_id ?? 0);
    }
}
