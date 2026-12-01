<?php

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;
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
            'owner_user_id' => User::factory(),
        ];
    }

    /**
     * A factory-created business is complete: its settings row exists
     * with the defaults, exactly as `CreateBusinessAction` creates it.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Business $business): void {
            BusinessSettings::factory()->create([
                'business_id' => $business->getKey(),
            ]);
        });
    }
}
