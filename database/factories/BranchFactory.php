<?php

namespace Database\Factories;

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'name_ar' => 'الفرع '.$this->faker->city(),
            'name_en' => $this->faker->city().' Branch',
            'status' => Branch::STATUS_ACTIVE,
        ];
    }
}
