<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Shared\Quantity\Quantity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Unit conversion for one product (F3.2, plan §0.5). All math goes
 * through brick/math — never floats. Factors are DECIMAL(18,8)
 * strings; quantities are `Quantity` (scale 3, half-up).
 *
 * Round-trip note: `toBase(fromBase(x))` is exact when the quantity
 * divides evenly. In general the error is bounded by
 * `factor × 0.5 × 10^(-scale)` (the intermediate rounding error
 * amplified by the factor) — see the E3.2 test for the concrete
 * numbers. Nothing here claims exactness for indivisible quantities.
 */
final class UnitConversionService
{
    /**
     * Convert an entered quantity in one of the product's units to
     * the base quantity: `base = unit_quantity × factor`, scale 3,
     * half-up. The entered quantity must respect the unit's
     * precision (checked here — a quantity with more decimals than
     * the unit allows is rejected).
     */
    public function toBase(Product $product, int $unitId, string $unitQuantity): Quantity
    {
        $row = $this->rowFor($product, $unitId);

        $this->assertPrecision($row, $unitQuantity);

        return Quantity::fromString($unitQuantity)->multiplyBy($row->conversion_factor);
    }

    /**
     * Convert a base quantity to one of the product's units:
     * `unit = base ÷ factor`, rounded to $scale (default 3),
     * half-up.
     */
    public function fromBase(Product $product, int $unitId, string $baseQuantity, int $scale = Quantity::STORAGE_SCALE): Quantity
    {
        $row = $this->rowFor($product, $unitId);

        $result = BigDecimal::of($baseQuantity)
            ->dividedBy(BigDecimal::of($row->conversion_factor), $scale, RoundingMode::HalfUp);

        return Quantity::fromString((string) $result);
    }

    /**
     * Freeze a snapshot of an entered quantity (plan §0.8): the
     * current factor and the unit's display name are captured now
     * and never change afterwards.
     */
    public function snapshot(Product $product, int $unitId, string $unitQuantity): UnitSnapshot
    {
        $row = $this->rowFor($product, $unitId);

        $this->assertPrecision($row, $unitQuantity);

        $quantity = Quantity::fromString($unitQuantity);
        $base = $quantity->multiplyBy($row->conversion_factor);

        return new UnitSnapshot(
            unitId: $row->unit_id,
            unitQuantity: $quantity,
            conversionFactor: $row->conversion_factor,
            baseQuantity: $base,
            unitDisplayName: $row->unit->name_ar,
        );
    }

    /**
     * Validate a conversion factor: numeric and strictly greater
     * than zero (E3.2). Returns the canonical scale-8 string.
     */
    public static function normaliseFactor(string $factor): string
    {
        if (! is_numeric($factor)) {
            throw new InvalidArgumentException('The conversion factor must be a number.');
        }

        $decimal = BigDecimal::of($factor);

        if ($decimal->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw new InvalidArgumentException('The conversion factor must be greater than zero.');
        }

        return (string) $decimal->toScale(8, RoundingMode::HalfUp);
    }

    private function rowFor(Product $product, int $unitId): ProductUnit
    {
        $row = $product->productUnits()->with('unit')->where('unit_id', $unitId)->first();

        if ($row === null) {
            throw new InvalidArgumentException('The unit is not assigned to this product.');
        }

        return $row;
    }

    private function assertPrecision(ProductUnit $row, string $unitQuantity): void
    {
        // Count the decimals of the VALUE, not
        // the string: '2.000' is two pieces, not
        // a three-decimal quantity (a stored
        // DECIMAL(18,3) always renders as x.000,
        // and a re-validation of a stored line
        // must not refuse it — F8.2).
        $fraction = str_contains($unitQuantity, '.')
            ? rtrim(substr($unitQuantity, (int) strpos($unitQuantity, '.') + 1), '0')
            : '';
        $decimals = strlen($fraction);

        if ($decimals > $row->unit->precision) {
            throw new InvalidArgumentException(
                "The quantity has more decimals than the unit '{$row->unit->name_ar}' allows.",
            );
        }
    }
}
