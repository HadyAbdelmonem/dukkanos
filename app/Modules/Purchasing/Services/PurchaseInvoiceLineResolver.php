<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Support\UnitConversionService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Turns raw invoice line input into the
 * calculator's input shape (F7.1). Resolves
 * the product (in-business), the variant
 * (belongs to the product) and the unit
 * snapshot (the F3.2 seam); a line without
 * a unit uses the product's base unit. Every
 * refusal is a clean ValidationException on
 * the `lines` key — never a raw 500.
 */
final class PurchaseInvoiceLineResolver
{
    public function __construct(
        private readonly UnitConversionService $units,
    ) {}

    /**
     * @param  list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, unit_cost: string, discount_amount?: string, discount_type?: string, discount_percent?: string, adjustment_direction?: string|null}>  $lines
     * @return list<array{product: Product, variant_id: int|null, unit_id: int|null, unit_quantity: string, conversion_factor: string, base_quantity: string, unit_cost: string, discount_amount: string, discount_type: string, discount_percent: string, adjustment_direction: string}>
     */
    public function resolve(Business $business, array $lines): array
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
                    'lines' => trans('purchasing.line_duplicate_key'),
                ]);
            }

            $seenKeys[$key] = true;

            $product = Product::query()
                ->where('business_id', $businessId)
                ->find($productId);

            if ($product === null) {
                throw ValidationException::withMessages([
                    'lines' => trans('purchasing.product_foreign'),
                ]);
            }

            if ($variantId !== null) {
                $variant = ProductVariant::query()
                    ->where('product_id', $productId)
                    ->find($variantId);

                if ($variant === null) {
                    throw ValidationException::withMessages([
                        'lines' => trans('purchasing.variant_foreign'),
                    ]);
                }
            }

            $unitQuantity = (string) $line['unit_quantity'];

            if ((float) $unitQuantity <= 0) {
                throw ValidationException::withMessages([
                    'lines' => trans('purchasing.quantity_positive'),
                ]);
            }

            if ((float) $line['unit_cost'] < 0) {
                throw ValidationException::withMessages([
                    'lines' => trans('purchasing.cost_negative'),
                ]);
            }

            // Line adjustment may be entered as a
            // percent of the line gross or as a
            // fixed amount (sales-invoice parity),
            // as a discount (default) or an addition
            // (زيادة) that increases the net before
            // tax. `discount_amount` stays the money
            // value the calculator consumes, signed:
            // negative for an addition.
            $discountType = (string) ($line['discount_type'] ?? 'amount');
            $discountPercent = (string) ($line['discount_percent'] ?? '0');
            $adjustmentDirection = ($line['adjustment_direction'] ?? 'discount') === 'addition'
                ? 'addition'
                : 'discount';

            // A discount percent caps at 100; an
            // addition percent may exceed the
            // gross but stays sane (<= 1000).
            $percentCap = $adjustmentDirection === 'addition' ? 1000 : 100;

            if (! in_array($discountType, ['percent', 'amount'], true)
                || (float) $discountPercent < 0
                || (float) $discountPercent > $percentCap
            ) {
                throw ValidationException::withMessages([
                    'lines' => trans('purchasing.discount_exceeds_line'),
                ]);
            }

            $discount = $discountType === 'percent'
                ? (string) BigDecimal::of($unitQuantity)
                    ->multipliedBy((string) $line['unit_cost'])
                    ->multipliedBy($discountPercent)
                    ->dividedBy('100', 4, RoundingMode::HalfUp)
                : (string) ($line['discount_amount'] ?? '0');

            if ((float) $discount < 0
                || ($adjustmentDirection === 'discount'
                    && (float) $discount > (float) $unitQuantity * (float) $line['unit_cost'])
            ) {
                throw ValidationException::withMessages([
                    'lines' => trans('purchasing.discount_exceeds_line'),
                ]);
            }

            if ($adjustmentDirection === 'addition') {
                $discount = (string) BigDecimal::of($discount)->negated()->toScale(4, RoundingMode::HalfUp);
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
                    'lines' => trans('purchasing.unit_unknown'),
                ]);
            }

            $resolved[] = [
                'product' => $product,
                'variant_id' => $variantId,
                'unit_id' => $unitId,
                'unit_quantity' => $unitQuantity,
                'conversion_factor' => $conversionFactor,
                'base_quantity' => $baseQuantity,
                'unit_cost' => (string) $line['unit_cost'],
                'discount_amount' => $discount,
                'discount_type' => $discountType,
                'discount_percent' => $discountType === 'percent' ? $discountPercent : '0',
                'adjustment_direction' => $adjustmentDirection,
            ];
        }

        return $resolved;
    }
}
