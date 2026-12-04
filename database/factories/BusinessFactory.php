<?php

namespace Database\Factories;

use App\Modules\Business\Actions\SeedDefaultAlertRulesAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Services\SeedBusinessRoles;
use App\Modules\Catalog\Support\SeedDefaultPriceList;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Business>
 */
class BusinessFactory extends Factory
{
    protected $model = Business::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->company(),
            'activity_preset' => $this->faker->randomElement(Business::ACTIVITY_PRESETS),
            'base_currency' => 'EGP',
            'timezone' => 'Africa/Cairo',
            'status' => Business::STATUS_ACTIVE,
        ];
    }

    /**
     * A factory-created business is complete: its settings row exists
     * with the defaults, its five template roles are seeded and its
     * default Retail price list exists, exactly as
     * `CreateBusinessAction` creates it. (The creator's member row
     * is made by the Action / the `createBusinessFor` test helper,
     * not the factory.)
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Business $business): void {
            BusinessSettings::factory()->create([
                'business_id' => $business->getKey(),
            ]);

            app(SeedBusinessRoles::class)->for($business);
            app(SeedDefaultAlertRulesAction::class)($business);
            app(SeedDefaultPriceList::class)->for($business);
        });
    }
}
