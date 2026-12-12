<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Models\AuditLog;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

final class RestoreProductAction extends Action
{
    protected function handle(mixed ...$args): Product
    {
        /** @var Product $product */
        /** @var User $actor */
        [$product, $actor] = $args;
        $product = Product::query()->lockForUpdate()->findOrFail($product->getKey());

        if ($product->status !== Product::STATUS_ARCHIVED) {
            return $product;
        }

        // A merge moves stock, reservations, aliases and supplier codes. It
        // cannot be undone by changing the archived duplicate's status.
        if (AuditLog::query()->where('business_id', $product->business_id)
            ->where('action', 'products.merged')
            ->where('changes->merged_product_id->new', (int) $product->getKey())->exists()) {
            throw ValidationException::withMessages(['product' => trans('catalog.restore_merged_product')]);
        }

        if ($product->category_id !== null && ! Category::query()->whereKey($product->category_id)
            ->where('business_id', $product->business_id)->where('status', Category::STATUS_ACTIVE)->exists()) {
            throw ValidationException::withMessages(['product' => trans('catalog.restore_product_category_first')]);
        }

        // Archiving previously switched off every variant without a snapshot.
        // Restoring the product must not silently turn discontinued variants on.
        $product->update(['status' => Product::STATUS_ACTIVE]);
        AuditLogger::record('products.restored', $product, [
            'status' => ['old' => Product::STATUS_ARCHIVED, 'new' => Product::STATUS_ACTIVE],
        ], $actor, $product->business_id);

        return $product;
    }
}
