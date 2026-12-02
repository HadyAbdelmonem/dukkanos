<?php

declare(strict_types=1);

namespace App\Modules\Parties\Models;

use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\CustomerGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer segment (F5.1): wholesale,
 * retail, …
 *
 * @property int $id
 * @property int $business_id
 * @property string $name_ar
 * @property string|null $name_en
 * @property bool $is_active
 */
#[Fillable(['business_id', 'name_ar', 'name_en', 'is_active'])]
final class CustomerGroup extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<CustomerGroupFactory> */
    use HasFactory;

    protected static function newFactory(): CustomerGroupFactory
    {
        return CustomerGroupFactory::new();
    }

    /** @return HasMany<Customer, $this> */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class, 'group_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
