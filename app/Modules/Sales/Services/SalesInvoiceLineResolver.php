<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Support\UnitConversionService;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Turns raw sales line input into the
 * pricing engine's input shape (F8.2),
 * mirroring the F7.1 purchase resolver.
 * Resolves the product (in-business), the
 * variant (belongs to the product) and the
 * unit snapshot (the F3.2 seam); a line
 * without a unit uses the product's base
 * unit. A cable line may name the roll it
 * is cut from — the roll must belong to
 * this business and product, be cuttable,
 * and hold the line's base quantity.
 * Every refusal is a clean ValidationException
 * on the `lines` key — never a raw 500.
 */
final class SalesInvoiceLineResolver
{
    public function __construct(
        private readonly UnitConversionService $units,
    ) {}

    /**
     * @param  list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, discount_percent?: string|null, discount_type?: string|null, discount_amount?: string|null, adjustment_direction?: string|null, unit_price_override?: string|null, is_tax_inclusive?: bool|null, cable_roll_id?: int|null, use_last_price?: bool|null}>  $lines
     * @return list<array{product: Product, variant_id: int|null, unit_id: int|null, unit_quantity: string, conversion_factor: string, base_quantity: string, discount_percent: string, discount_type: string, discount_amount: string|null, adjustment_direction: string, unit_price_override: string|null, is_tax_inclusive: bool|null, cable_roll_id: int|null, use_last_price: bool}>
     */
    public function resolve(Business $business, array $lines, ?int $warehouseId = null): array
    {
        $businessId = (int) $business->getKey();
        $resolved = [];
        $seenKeys = [];

        foreach ($lines as $line) {
            $productId = (int) $line['product_id'];
            $variantId = ($line['variant_id'] ?? null) !== null ? (int) $line['variant_id'] : null;

            $key = $productId.':'.($variantId ?? 0);

            if (isset($seenKeys[$key])) {
                throw ValidationException::withMessages([
                    'lines' => trans('sales.line_duplicate_key'),
                ]);
            }

            $seenKeys[$key] = true;

            $product = Product::query()
                ->where('business_id', $businessId)
                ->find($productId);

            if ($product === null) {
                throw ValidationException::withMessages([
                    'lines' => trans('sales.product_foreign'),
                ]);
            }

            if ($variantId !== null) {
                $variant = ProductVariant::query()
                    ->where('product_id', $productId)
                    ->find($variantId);

                if ($variant === null) {
                    throw ValidationException::withMessages([
                        'lines' => trans('sales.variant_foreign'),
                    ]);
                }
            }

            $unitQuantity = (string) $line['unit_quantity'];

            if ((float) $unitQuantity <= 0) {
                throw ValidationException::withMessages([
                    'lines' => trans('sales.quantity_positive'),
                ]);
            }

            $discountPercent = (string) ($line['discount_percent'] ?? '0');

            $adjustmentDirection = ($line['adjustment_direction'] ?? 'discount') === 'addition'
                ? 'addition'
                : 'discount';

            // A discount percent caps at 100; an
            // addition percent may exceed the
            // gross but stays sane (<= 1000).
            $percentCap = $adjustmentDirection === 'addition' ? 1000 : 100;

            if ((float) $discountPercent < 0 || (float) $discountPercent > $percentCap) {
                throw ValidationException::withMessages([
                    'lines' => trans('sales.discount_percent_range'),
                ]);
            }

            // The line discount is a percent —
            // or a fixed amount (`discount_type`
            // = `amount`). An amount discount is
            // validated against the gross in the
            // pricing engine (it is clamped
            // there); here only its sign is
            // checked. An explicit unit price is
            // validated here too — the engine
            // enforces the `sales.edit_price`
            // permission for it.
            $discountType = ($line['discount_type'] ?? 'percent') === 'amount' ? 'amount' : 'percent';

            $discountAmount = ($line['discount_amount'] ?? null) !== null && (string) $line['discount_amount'] !== ''
                ? (string) $line['discount_amount']
                : null;

            if ($discountAmount !== null && (float) $discountAmount < 0) {
                throw ValidationException::withMessages([
                    'lines' => trans('sales.discount_amount_range'),
                ]);
            }

            $unitPriceOverride = ($line['unit_price_override'] ?? null) !== null && (string) $line['unit_price_override'] !== ''
                ? (string) $line['unit_price_override']
                : null;

            if ($unitPriceOverride !== null && (float) $unitPriceOverride < 0) {
                throw ValidationException::withMessages([
                    'lines' => trans('sales.unit_price_override_range'),
                ]);
            }

            $unitId = ($line['unit_id'] ?? null) !== null ? (int) $line['unit_id'] : null;

            try {
                if ($unitId !== null) {
                    $snapshot = $this->units->snapshot($product, $unitId, $unitQuantity);
                    $conversionFactor = (string) $snapshot->conversionFactor;
                    $baseQuantity = $snapshot->baseQuantity->toStorageString();
                } else {
                    $baseUnit = $product->productUnits()
                        ->where('unit_role', ProductUnit::ROLE_BASE)
                        ->first();
                    $unitId = $baseUnit !== null ? (int) $baseUnit->unit_id : null;
                    $conversionFactor = '1.00000000';
                    $baseQuantity = $unitQuantity;
                }
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages([
                    'lines' => trans('sales.unit_unknown'),
                ]);
            }

            $cableRollId = ($line['cable_roll_id'] ?? null) !== null ? (int) $line['cable_roll_id'] : null;

            if ($cableRollId !== null) {
                $roll = CableRoll::query()
                    ->where('business_id', $businessId)
                    ->find($cableRollId);

                if ($roll === null || (int) $roll->product_id !== $productId) {
                    throw ValidationException::withMessages([
                        'lines' => trans('sales.roll_foreign'),
                    ]);
                }

                if (! in_array($roll->status, [CableRoll::STATUS_AVAILABLE, CableRoll::STATUS_OPENED], true)) {
                    throw ValidationException::withMessages([
                        'lines' => trans('sales.roll_not_cuttable'),
                    ]);
                }

                // The cut removes the length from
                // the ROLL's warehouse — a roll in
                // another warehouse cannot serve
                // this invoice.
                if ($warehouseId !== null
                    && $roll->warehouse_id !== null
                    && (int) $roll->warehouse_id !== $warehouseId
                ) {
                    throw ValidationException::withMessages([
                        'lines' => trans('sales.roll_warehouse_mismatch'),
                    ]);
                }

                if (BigDecimal::of($baseQuantity)->isGreaterThan(BigDecimal::of($roll->remaining_length_m))) {
                    throw ValidationException::withMessages([
                        'lines' => trans('sales.roll_short'),
                    ]);
                }
            }

            $resolved[] = [
                'product' => $product,
                'variant_id' => $variantId,
                'unit_id' => $unitId,
                'unit_quantity' => $unitQuantity,
                'conversion_factor' => $conversionFactor,
                'base_quantity' => $baseQuantity,
                'discount_percent' => $discountPercent,
                'discount_type' => $discountType,
                'discount_amount' => $discountAmount,
                'adjustment_direction' => $adjustmentDirection,
                'unit_price_override' => $unitPriceOverride,
                'is_tax_inclusive' => $line['is_tax_inclusive'] ?? null,
                'cable_roll_id' => $cableRollId,
                'use_last_price' => (bool) ($line['use_last_price'] ?? false),
            ];
        }

        return $resolved;
    }
}
