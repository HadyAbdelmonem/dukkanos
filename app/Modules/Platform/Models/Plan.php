<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models;

use App\Modules\Business\Models\Business;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A subscription tier (18 Dec 2026). Pure console data: the platform
 * owner names it, sets how many branches and employees it allows and
 * what it costs per month, then assigns it to a shop.
 *
 * The limits are ceilings, not switches: the only thing the app
 * enforces is the employee limit on new invitations (see
 * App\Modules\Business\Support\SeatUsage). A NULL limit means the
 * plan sets none.
 *
 * @property int $id
 * @property string $name
 * @property int|null $max_branches
 * @property int|null $max_employees
 * @property string|null $monthly_price
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'max_branches', 'max_employees', 'monthly_price', 'is_active', 'sort_order'])]
final class Plan extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'max_branches' => 'integer',
            'max_employees' => 'integer',
            'monthly_price' => 'decimal:2',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return HasMany<Business, $this> */
    public function businesses(): HasMany
    {
        return $this->hasMany(Business::class);
    }

    public function limitsEmployees(): bool
    {
        return $this->max_employees !== null;
    }
}
