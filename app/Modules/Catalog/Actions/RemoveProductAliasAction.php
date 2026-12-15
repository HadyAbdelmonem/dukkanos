<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAlias;
use App\Modules\Catalog\Support\ProductSearchTextService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Remove a search alias from a product (F3.1). The product's
 * search text is rebuilt (the alias no longer contributes).
 */
final class RemoveProductAliasAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var ProductAlias $alias */
        /** @var User $actor */
        [$alias, $actor] = $args;

        /** @var Product $product */
        $product = $alias->product;
        $businessId = $product->business_id;

        $alias->delete();

        app(ProductSearchTextService::class)->rebuild($product->fresh());

        AuditLogger::record('aliases.deleted', $alias, [
            'alias' => ['old' => $alias->alias, 'new' => null],
        ], $actor, $businessId);

        return null;
    }
}
