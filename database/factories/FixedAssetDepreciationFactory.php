<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Accounting\Models\FixedAsset;
use App\Modules\Accounting\Models\FixedAssetDepreciation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FixedAssetDepreciation>
 */
final class FixedAssetDepreciationFactory extends Factory
{
    protected $model = FixedAssetDepreciation::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'fixed_asset_id' => FixedAsset::factory(),
            'period' => '2026-02',
            'amount' => '100.0000',
            'journal_entry_id' => null,
        ];
    }
}
