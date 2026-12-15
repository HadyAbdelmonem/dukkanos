<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\PriceList;

/**
 * Seeds the default Retail price list for a business (F3.3,
 * plan §0.8). Idempotent.
 */
final class SeedDefaultPriceList
{
    public function for(Business $business): PriceList
    {
        return PriceList::firstOrCreate(
            ['business_id' => $business->getKey(), 'name' => 'Retail'],
            ['status' => PriceList::STATUS_ACTIVE],
        );
    }
}
