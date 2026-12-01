<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAttribute;
use App\Modules\Catalog\Support\ProductSearchTextService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Remove one attribute of a product (F3.1). The product's search
 * text is rebuilt (the attribute name/value no longer contribute).
 */
final class RemoveProductAttributeAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var ProductAttribute $attribute */
        /** @var User $actor */
        [$attribute, $actor] = $args;

        /** @var Product $product */
        $product = $attribute->product;
        $businessId = $product->business_id;

        $attribute->delete();

        app(ProductSearchTextService::class)->rebuild($product->fresh());

        AuditLogger::record('attributes.deleted', $attribute, [
            'attribute_name' => ['old' => $attribute->attribute_name, 'new' => null],
        ], $actor, $businessId);

        return null;
    }
}
