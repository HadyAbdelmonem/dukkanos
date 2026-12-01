<?php

namespace Database\Factories;

use App\Modules\Business\Models\Permission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Permission>
 */
class PermissionFactory extends Factory
{
    protected $model = Permission::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->slug(2),
            'scope' => Permission::SCOPE_TENANT,
            'description' => $this->faker->sentence(),
        ];
    }
}
