<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Archive a product (F3.1). Its variants are archived in the same
 * transaction. Un-archiving restores the product only — variants
 * keep whatever state they had.
 */
final class ArchiveProductAction extends Action
{
    protected function handle(mixed ...$args): Product
    {
        /** @var Product $product */
        /** @var User $actor */
        [$product, $actor] = $args;

        $product->update(['status' => Product::STATUS_ARCHIVED]);
        $product->variants()->update(['is_active' => false]);

        AuditLogger::record('products.archived', $product, [
            'status' => ['old' => Product::STATUS_ACTIVE, 'new' => Product::STATUS_ARCHIVED],
        ], $actor, $product->business_id);

        return $product;
    }
}
