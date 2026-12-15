<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * Change a product's base unit (F3.2, plan §0.6). The new base
 * must already be assigned to the product. Every other factor is
 * re-expressed relative to the new base in the same transaction:
 * `new_factor(u) = old_factor(u) / old_factor(new_base)` at
 * scale 8, half-up. Historical snapshots are NOT recomputed —
 * they froze the old factors.
 */
final class SetBaseUnitAction extends Action
{
    protected function handle(mixed ...$args): Product
    {
        /** @var Product $product */
        /** @var User $actor */
        [$product, $unitId, $actor] = $args;

        $newBase = $product->productUnits()->where('unit_id', $unitId)->first();
        if ($newBase === null) {
            throw ValidationException::withMessages([
                'unit_id' => trans('units.unit_not_assigned'),
            ]);
        }

        if ($newBase->isBase()) {
            return $product;
        }

        $oldBase = $product->baseUnit();
        $divisor = BigDecimal::of($newBase->conversion_factor);

        $before = $product->productUnits()->get()
            ->mapWithKeys(fn (ProductUnit $row) => [$row->unit_id => $row->conversion_factor])
            ->all();

        foreach ($product->productUnits()->get() as $row) {
            if ($row->getKey() === $newBase->getKey()) {
                $row->update(['unit_role' => ProductUnit::ROLE_BASE, 'conversion_factor' => '1']);

                continue;
            }

            $newFactor = (string) BigDecimal::of($row->conversion_factor)
                ->dividedBy($divisor, 8, RoundingMode::HalfUp);
            $newRole = $row->isBase() ? ProductUnit::ROLE_SELLING : $row->unit_role;
            $row->update(['unit_role' => $newRole, 'conversion_factor' => $newFactor]);
        }

        $after = $product->fresh()->productUnits()->get()
            ->mapWithKeys(fn (ProductUnit $row) => [$row->unit_id => $row->conversion_factor])
            ->all();

        AuditLogger::record('products.base_unit_changed', $product, [
            'base_unit_id' => ['old' => $oldBase?->unit_id, 'new' => $unitId],
            'conversion_factors' => ['old' => $before, 'new' => $after],
        ], $actor, $product->business_id);

        return $product;
    }
}
