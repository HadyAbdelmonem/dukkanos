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
 * Update a variant (F3.1). Same business-wide SKU/barcode
 * uniqueness as create, ignoring the variant itself.
 *
 * @param  array{name?: string, sku?: string, barcode?: string|null, is_active?: bool}  $data
 */
final class UpdateVariantAction extends Action
{
    protected function handle(mixed ...$args): ProductVariant
    {
        /** @var ProductVariant $variant */
        /** @var User $actor */
        [$variant, $data, $actor] = $args;

        /** @var Product $product */
        $product = $variant->product;
        $businessId = $product->business_id;

        if (isset($data['sku'])
            && CatalogUniqueness::skuTaken($businessId, $data['sku'], null, $variant->getKey())) {
            throw ValidationException::withMessages([
                'sku' => trans('catalog.sku_taken'),
            ]);
        }

        if (array_key_exists('barcode', $data) && $data['barcode'] !== null
            && CatalogUniqueness::barcodeTaken($businessId, $data['barcode'], null, $variant->getKey())) {
            throw ValidationException::withMessages([
                'barcode' => trans('catalog.barcode_taken'),
            ]);
        }

        $before = $variant->only(['name', 'sku', 'barcode', 'is_active']);

        $variant->update(array_filter([
            'name' => $data['name'] ?? null,
            'sku' => $data['sku'] ?? null,
            'barcode' => $data['barcode'] ?? null,
            'is_active' => $data['is_active'] ?? null,
        ], fn ($v, $k) => array_key_exists($k, $data), ARRAY_FILTER_USE_BOTH));

        $after = $variant->fresh()->only(array_keys($before));
        $changes = [];
        foreach ($after as $field => $new) {
            if ((string) $before[$field] !== (string) $new) {
                $changes[$field] = ['old' => $before[$field], 'new' => $new];
            }
        }

        AuditLogger::record('variants.updated', $variant, $changes, $actor, $businessId);

        return $variant;
    }
}
