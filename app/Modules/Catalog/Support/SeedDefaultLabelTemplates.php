<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\LabelTemplate;

/**
 * Seeds the two default label templates for a business
 * (F3.8, plan §0.5). Idempotent.
 */
final class SeedDefaultLabelTemplates
{
    public function for(Business $business): void
    {
        LabelTemplate::firstOrCreate(
            ['business_id' => $business->getKey(), 'name' => '50 × 30 مم'],
            [
                'width_mm' => '50.0',
                'height_mm' => '30.0',
                'columns' => 1,
                'show_name' => true,
                'show_price' => true,
                'show_sku' => true,
                'is_default' => true,
            ],
        );

        LabelTemplate::firstOrCreate(
            ['business_id' => $business->getKey(), 'name' => 'A4 — 21 ملصق'],
            [
                'width_mm' => '63.5',
                'height_mm' => '38.1',
                'columns' => 3,
                'show_name' => true,
                'show_price' => true,
                'show_sku' => true,
                'is_default' => false,
            ],
        );
    }
}
