<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\SupplierProductCode;
use App\Modules\Catalog\Support\ProductSearchTextService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Remove a supplier product code (F3.4). The product's
 * search_text is rebuilt so the removed code stops matching.
 */
final class RemoveSupplierProductCodeAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var SupplierProductCode $row */
        /** @var User $actor */
        [$row, $actor] = $args;

        $product = $row->product;
        $businessId = $row->business_id;

        $row->delete();

        if ($product !== null) {
            app(ProductSearchTextService::class)->rebuild($product->fresh());
        }

        AuditLogger::record('supplier_codes.deleted', $row, [], $actor, $businessId);

        return null;
    }
}
