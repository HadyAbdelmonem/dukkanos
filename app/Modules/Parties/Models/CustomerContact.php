<?php

declare(strict_types=1);

namespace App\Modules\Parties\Models;

use Database\Factories\CustomerContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A contact person of a customer (F5.1).
 * One primary contact per customer, enforced
 * by the create/update Actions.
 *
 * @property int $id
 * @property int $customer_id
 * @property string $name
 * @property string|null $role
 * @property string $phone
 * @property string|null $email
 * @property bool $is_primary
 */
#[Fillable(['customer_id', 'name', 'role', 'phone', 'email', 'is_primary'])]
final class CustomerContact extends Model
{
    /** @use HasFactory<CustomerContactFactory> */
    use HasFactory;

    protected static function newFactory(): CustomerContactFactory
    {
        return CustomerContactFactory::new();
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }
}
