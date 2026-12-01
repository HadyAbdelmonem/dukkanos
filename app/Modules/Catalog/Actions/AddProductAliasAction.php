<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAlias;
use App\Modules\Catalog\Support\ProductSearchTextService;
use App\Modules\Identity\Models\User;
use App\Shared\Arabic\ArabicNormalizer;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Add a search alias to a product (F3.1). The alias is stored
 * normalised and must point to exactly one product per business.
 * The product's search text is rebuilt.
 */
final class AddProductAliasAction extends Action
{
    protected function handle(mixed ...$args): ProductAlias
    {
        /** @var Product $product */
        /** @var User $actor */
        [$product, $alias, $actor] = $args;

        $normalised = ArabicNormalizer::normalize($alias);

        if ($normalised === '') {
            throw ValidationException::withMessages([
                'alias' => trans('catalog.alias_empty'),
            ]);
        }

        $taken = ProductAlias::query()
            ->where('alias', $normalised)
            ->whereHas('product', fn ($q) => $q->where('business_id', $product->business_id))
            ->where('product_id', '!=', $product->getKey())
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages([
                'alias' => trans('catalog.alias_taken'),
            ]);
        }

        $aliasRow = ProductAlias::firstOrCreate([
            'product_id' => $product->getKey(),
            'alias' => $normalised,
        ]);

        app(ProductSearchTextService::class)->rebuild($product->fresh());

        AuditLogger::record('aliases.created', $aliasRow, [], $actor, $product->business_id);

        return $aliasRow;
    }
}
