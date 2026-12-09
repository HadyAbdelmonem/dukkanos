<?php

declare(strict_types=1);

namespace App\Modules\Parties\Models;

use App\Modules\Catalog\Models\PriceList;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer (F5.1): group, normalized
 * Egyptian phone, tax ID, credit limit,
 * payment terms, default price list, status,
 * notes, opening balance, tags. The opening
 * balance is a real receivable — it posts a
 * journal at creation (CreateCustomerAction)
 * and is immutable afterwards.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $group_id
 * @property string $code
 * @property string $name
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $tax_id
 * @property string $credit_limit
 * @property int $payment_terms_days
 * @property int|null $default_price_list_id
 * @property string $status
 * @property string|null $notes
 * @property string $opening_balance
 * @property array<int, string>|null $tags
 * @property bool $is_walk_in
 * @property int|null $merged_into_customer_id
 * @property bool $marketing_consent
 */
#[Fillable(['business_id', 'group_id', 'code', 'name', 'phone', 'email', 'tax_id', 'credit_limit', 'payment_terms_days', 'default_price_list_id', 'status', 'notes', 'opening_balance', 'tags', 'is_walk_in', 'merged_into_customer_id', 'marketing_consent'])]
final class Customer extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_BLOCKED = 'blocked';

    /** A duplicate merged into another customer (F12.8). Archived, never deleted. */
    public const STATUS_ARCHIVED = 'archived';

    protected static function newFactory(): CustomerFactory
    {
        return CustomerFactory::new();
    }

    /** @return BelongsTo<CustomerGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'group_id');
    }

    /** @return BelongsTo<PriceList, $this> */
    public function defaultPriceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class, 'default_price_list_id');
    }

    /** @return HasMany<CustomerContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class);
    }

    /** @return HasMany<CustomerAddress, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function isBlocked(): bool
    {
        return $this->status === self::STATUS_BLOCKED;
    }

    public function isArchived(): bool
    {
        return $this->status === self::STATUS_ARCHIVED;
    }

    /** @return BelongsTo<Customer, $this> */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'merged_into_customer_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:4',
            'opening_balance' => 'decimal:4',
            'tags' => 'array',
            'is_walk_in' => 'boolean',
            'marketing_consent' => 'boolean',
        ];
    }
}
