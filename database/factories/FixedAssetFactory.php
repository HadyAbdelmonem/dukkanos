<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\FixedAsset;
use App\Modules\Business\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FixedAsset>
 */
final class FixedAssetFactory extends Factory
{
    protected $model = FixedAsset::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'name' => 'معدة اختبار',
            'category' => FixedAsset::CATEGORY_EQUIPMENT,
            // The default equipment account (1620) of the asset's
            // own business: the chart is seeded on demand (the
            // seeder is idempotent), so the factory works even
            // when the caller only passes a business.
            'asset_account_id' => function (array $attributes): int {
                $business = $attributes['business_id'] instanceof Business
                    ? $attributes['business_id']
                    : Business::query()->findOrFail((int) $attributes['business_id']);

                app(SeedDefaultChartOfAccountsAction::class)($business, null);

                return (int) ChartOfAccount::query()
                    ->where('business_id', $business->getKey())
                    ->where('code', '1620')
                    ->firstOrFail()
                    ->getKey();
            },
            'acquisition_date' => '2026-01-15',
            'cost' => '1200.0000',
            'salvage_value' => '0.0000',
            'useful_life_months' => 12,
            'status' => FixedAsset::STATUS_ACTIVE,
            'acquisition_journal_entry_id' => null,
            'disposed_at' => null,
            'disposal_sale_amount' => null,
            'disposal_journal_entry_id' => null,
            'notes' => null,
            'created_by' => null,
        ];
    }
}
