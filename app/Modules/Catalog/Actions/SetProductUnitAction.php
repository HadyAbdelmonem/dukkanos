<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Catalog\Support\UnitConversionService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Assign a unit to a product, or update an existing assignment
 * (F3.2). The first unit assigned to a product becomes its base
 * (role forced to `base`, factor forced to `1`); afterwards the
 * base can only change via `SetBaseUnitAction`. A base row's
 * factor may never be set to anything but 1.
 *
 * @param  array{unit_id: int, unit_role?: string, conversion_factor?: string, barcode?: string|null}  $data
 */
final class SetProductUnitAction extends Action
{
    protected function handle(mixed ...$args): ProductUnit
    {
        /** @var Product $product */
        /** @var User $actor */
        [$product, $data, $actor] = $args;

        $unit = Unit::query()->where('business_id', $product->business_id)->find($data['unit_id']);
        if ($unit === null) {
            throw ValidationException::withMessages([
                'unit_id' => trans('units.unit_not_found'),
            ]);
        }

        $existing = $product->productUnits()->where('unit_id', $data['unit_id'])->first();
        $hasBase = $product->baseUnit() !== null;

        $role = $data['unit_role'] ?? ProductUnit::ROLE_SELLING;
        $factor = $data['conversion_factor'] ?? '1';

        if (! $hasBase) {
            // First assignment is the base, whatever was asked.
            $role = ProductUnit::ROLE_BASE;
            $factor = '1';
        }

        if ($role === ProductUnit::ROLE_BASE && $hasBase
            && ($existing === null || ! $existing->isBase())) {
            throw ValidationException::withMessages([
                'unit_role' => trans('units.base_exists'),
            ]);
        }

        if ($role === ProductUnit::ROLE_BASE) {
            $factor = '1';
        } else {
            $factor = UnitConversionService::normaliseFactor($factor);
        }

        if (($data['barcode'] ?? null) !== null) {
            $collision = $product->productUnits()
                ->where('barcode', $data['barcode'])
                ->when($existing !== null, fn ($q) => $q->where('id', '!=', $existing->getKey()))
                ->exists();
            if ($collision) {
                throw ValidationException::withMessages([
                    'barcode' => trans('units.barcode_taken'),
                ]);
            }
        }

        $row = ProductUnit::updateOrCreate(
            ['product_id' => $product->getKey(), 'unit_id' => $data['unit_id']],
            [
                'unit_role' => $role,
                'conversion_factor' => $factor,
                'barcode' => $data['barcode'] ?? null,
            ],
        );

        AuditLogger::record(
            $existing === null ? 'product_units.created' : 'product_units.updated',
            $row,
            [],
            $actor,
            $product->business_id,
        );

        return $row;
    }
}
