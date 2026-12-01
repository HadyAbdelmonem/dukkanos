<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductRelationship;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Adds a product relationship (F3.11): guards the
 * self-relation, the same-business rule, the active
 * rule and the duplicate, then audits the add.
 */
final class AddProductRelationshipAction extends Action
{
    protected function handle(mixed ...$args): ProductRelationship
    {
        /** @var Product $product */
        /** @var Product $related */
        /** @var User $actor */
        [$product, $related, $type, $actor] = $args;
        $businessId = $product->business_id;

        if ((int) $related->getKey() === (int) $product->getKey()) {
            throw ValidationException::withMessages([
                'related_product_id' => trans('catalog.relationship_self'),
            ]);
        }

        if ((int) $related->business_id !== (int) $businessId) {
            throw ValidationException::withMessages([
                'related_product_id' => trans('catalog.relationship_foreign'),
            ]);
        }

        if ($product->status !== Product::STATUS_ACTIVE
            || $related->status !== Product::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'related_product_id' => trans('catalog.relationship_archived'),
            ]);
        }

        $exists = ProductRelationship::query()
            ->where('business_id', $businessId)
            ->where('product_id', $product->getKey())
            ->where('related_product_id', $related->getKey())
            ->where('type', $type)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'related_product_id' => trans('catalog.relationship_exists'),
            ]);
        }

        $relationship = ProductRelationship::create([
            'business_id' => $businessId,
            'product_id' => $product->getKey(),
            'related_product_id' => $related->getKey(),
            'type' => $type,
            'created_by' => $actor->getKey(),
        ]);

        AuditLogger::record('products.relationship_added', $product, [
            'related_product_id' => $related->getKey(),
            'type' => $type,
        ], $actor, $businessId);

        return $relationship;
    }
}
