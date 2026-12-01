<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductRelationship;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Removes a product relationship (F3.11): the row is
 * deleted (it is configuration, not a posted
 * document) and the removal is audited.
 */
final class RemoveProductRelationshipAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Product $product */
        /** @var ProductRelationship $relationship */
        /** @var User $actor */
        [$product, $relationship, $actor] = $args;

        $relationship->delete();

        AuditLogger::record('products.relationship_removed', $product, [
            'related_product_id' => $relationship->related_product_id,
            'type' => $relationship->type,
        ], $actor, $product->business_id);

        return null;
    }
}
