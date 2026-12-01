<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Remove a unit assignment from a product (F3.2). The base unit
 * cannot be removed — set another base first.
 */
final class RemoveProductUnitAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var ProductUnit $row */
        /** @var User $actor */
        [$row, $actor] = $args;

        if ($row->isBase()) {
            throw ValidationException::withMessages([
                'unit' => trans('units.cannot_remove_base'),
            ]);
        }

        /** @var Product $product */
        $product = $row->product;
        $businessId = $product->business_id;

        $row->delete();

        AuditLogger::record('product_units.deleted', $row, [
            'unit_id' => ['old' => $row->unit_id, 'new' => null],
        ], $actor, $businessId);

        return null;
    }
}
