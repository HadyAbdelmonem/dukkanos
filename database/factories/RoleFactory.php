<?php

namespace Database\Factories;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    protected $model = Role::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'name' => $this->faker->unique()->jobTitle(),
            'template' => RoleTemplates::TEMPLATE_CUSTOM,
        ];
    }
}
