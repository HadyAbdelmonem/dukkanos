<?php

declare(strict_types=1);

namespace App\Modules\Parties\Models;

use Database\Factories\CustomerAddressFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One address of a customer (F5.1). One
 * default address per customer, enforced by
 * the create/update Actions.
 *
 * @property int $id
 * @property int $customer_id
 * @property string $label
 * @property string|null $governorate
 * @property string|null $city
 * @property string|null $address
 * @property bool $is_default
 */
#[Fillable(['customer_id', 'label', 'governorate', 'city', 'address', 'is_default'])]
final class CustomerAddress extends Model
{
    /** @use HasFactory<CustomerAddressFactory> */
    use HasFactory;

    protected static function newFactory(): CustomerAddressFactory
    {
        return CustomerAddressFactory::new();
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }
}
