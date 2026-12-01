<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Support\CatalogUniqueness;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Create a variant of a variant-type product (F3.1). Variants on
 * stock/service products are refused. The variant SKU must be
 * unique per business and must not collide with any product SKU;
 * the barcode follows the same rule when given.
 *
 * @param  array{name: string, sku: string, barcode?: string|null}  $data
 */
final class CreateVariantAction extends Action
{
    protected function handle(mixed ...$args): ProductVariant
    {
        /** @var Product $product */
        /** @var User $actor */
        [$product, $data, $actor] = $args;

        if (! $product->isVariantType()) {
            throw ValidationException::withMessages([
                'product' => trans('catalog.product_not_variant_type'),
            ]);
        }

        if (CatalogUniqueness::skuTaken($product->business_id, $data['sku'])) {
            throw ValidationException::withMessages([
                'sku' => trans('catalog.sku_taken'),
            ]);
        }

        if (($data['barcode'] ?? null) !== null
            && CatalogUniqueness::barcodeTaken($product->business_id, $data['barcode'])) {
            throw ValidationException::withMessages([
                'barcode' => trans('catalog.barcode_taken'),
            ]);
        }

        $variant = ProductVariant::create([
            'product_id' => $product->getKey(),
            'name' => $data['name'],
            'sku' => $data['sku'],
            'barcode' => $data['barcode'] ?? null,
            'is_active' => true,
        ]);

        AuditLogger::record('variants.created', $variant, [], $actor, $product->business_id);

        return $variant;
    }
}
