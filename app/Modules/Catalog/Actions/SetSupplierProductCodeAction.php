<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\SupplierProductCode;
use App\Modules\Catalog\Support\ProductSearchTextService;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Set a supplier product code + name for a product (F3.4
 * code, F3.5 name). The code and the name become searchable
 * (exact lookup + search_text). The (supplier, code) pair
 * must be unique in the business.
 *
 * @param  array{supplier_id?: int|null, supplier_code: string, supplier_name?: string|null}  $data
 */
final class SetSupplierProductCodeAction extends Action
{
    protected function handle(mixed ...$args): SupplierProductCode
    {
        /** @var Product $product */
        /** @var User $actor */
        [$product, $data, $actor] = $args;

        if (($data['supplier_id'] ?? null) !== null && ! Supplier::query()->where('business_id', $product->business_id)->whereKey($data['supplier_id'])->exists()) {
            throw ValidationException::withMessages([
                'supplier_id' => trans('catalog.supplier_not_found'),
            ]);
        }

        $exists = SupplierProductCode::query()
            ->where('business_id', $product->business_id)
            ->where('supplier_id', $data['supplier_id'] ?? null)
            ->where('supplier_code', $data['supplier_code'])

            ->where('product_id', '!=', $product->getKey())
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'supplier_code' => trans('catalog.supplier_code_taken'),
            ]);
        }

        $row = SupplierProductCode::updateOrCreate(
            [
                'business_id' => $product->business_id,
                'product_id' => $product->getKey(),
                'supplier_code' => $data['supplier_code'],
            ],
            [
                'supplier_id' => $data['supplier_id'] ?? null,
                'supplier_name' => $data['supplier_name'] ?? null,
            ],
        );

        app(ProductSearchTextService::class)->rebuild($product->fresh());

        AuditLogger::record('supplier_codes.created', $row, [], $actor, $product->business_id);

        return $row;
    }
}
