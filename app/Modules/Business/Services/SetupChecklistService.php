<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;

/**
 * Setup checklist (F12.7). The steps are computed from LIVE state, never
 * from stored booleans — a stored "products done" flag would drift the
 * moment someone deletes the only product, while a live count cannot.
 * Each step carries the URL that completes it (the branch step points
 * at the business page, where branches are managed — there is no
 * branches index route).
 */
final class SetupChecklistService
{
    /**
     * @return list<array{key: string, done: bool, url: string}>
     */
    public function steps(Business $business): array
    {
        $businessId = (int) $business->getKey();
        $base = "/businesses/{$businessId}";

        return [
            [
                'key' => 'chart',
                'done' => ChartOfAccount::query()->where('business_id', $businessId)->exists(),
                'url' => "{$base}/accounting/chart",
            ],
            [
                'key' => 'branch',
                'done' => Branch::query()->where('business_id', $businessId)->exists(),
                'url' => $base,
            ],
            [
                'key' => 'warehouse',
                'done' => Warehouse::query()->where('business_id', $businessId)->exists(),
                'url' => "{$base}/warehouses",
            ],
            [
                'key' => 'cash_account',
                'done' => CashAccount::query()->where('business_id', $businessId)->exists(),
                'url' => "{$base}/cash-accounts",
            ],
            [
                'key' => 'product',
                'done' => Product::query()->where('business_id', $businessId)->exists(),
                'url' => "{$base}/products",
            ],
            [
                'key' => 'price',
                'done' => ProductPrice::query()->where('business_id', $businessId)->exists(),
                'url' => "{$base}/price-lists",
            ],
            [
                'key' => 'tax_rate',
                'done' => TaxRate::query()->where('business_id', $businessId)->exists(),
                'url' => "{$base}/catalog/tax",
            ],
            [
                'key' => 'customer',
                'done' => Customer::query()->where('business_id', $businessId)->where('is_walk_in', false)->exists(),
                'url' => "{$base}/parties/customers",
            ],
        ];
    }

    public function doneCount(Business $business): int
    {
        return count(array_filter($this->steps($business), fn (array $step): bool => $step['done']));
    }

    public function totalCount(Business $business): int
    {
        return count($this->steps($business));
    }

    public function isComplete(Business $business): bool
    {
        return $this->doneCount($business) === $this->totalCount($business);
    }
}
