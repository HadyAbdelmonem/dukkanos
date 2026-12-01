<?php

namespace Database\Factories;

use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\MemberRole;
use App\Modules\Business\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MemberRole>
 */
class MemberRoleFactory extends Factory
{
    protected $model = MemberRole::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_member_id' => BusinessMember::factory(),
            'role_id' => Role::factory(),
            'branch_id' => null,
            'warehouse_id' => null,
            'cash_account_id' => null,
        ];
    }
}
