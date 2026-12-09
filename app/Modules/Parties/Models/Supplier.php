<?php

declare(strict_types=1);

namespace App\Modules\Parties\Models;

use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A supplier (F5.2): normalized Egyptian
 * phone, tax ID, payment terms, status,
 * notes, opening balance, tags. The opening
 * balance is a real payable — it posts a
 * journal at creation (CreateSupplierAction)
 * and is immutable afterwards.
 *
 * @property int $id
 * @property int $business_id
 * @property string $code
 * @property string $name
 * @property string|null $phone
 * @property string|null $tax_id
 * @property string|null $bank_account
 * @property string|null $group_name
 * @property int $payment_terms_days
 * @property string $status
 * @property string|null $notes
 * @property string $opening_balance
 * @property array<int, string>|null $tags
 * @property bool $is_walk_in
 */
#[Fillable(['business_id', 'code', 'name', 'phone', 'tax_id', 'bank_account', 'group_name', 'payment_terms_days', 'status', 'notes', 'opening_balance', 'tags', 'is_walk_in'])]
final class Supplier extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<SupplierFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_BLOCKED = 'blocked';

    protected static function newFactory(): SupplierFactory
    {
        return SupplierFactory::new();
    }

    /** @return HasMany<SupplierContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(SupplierContact::class);
    }

    /** @return HasMany<SupplierAddress, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(SupplierAddress::class);
    }

    public function isBlocked(): bool
    {
        return $this->status === self::STATUS_BLOCKED;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:4',
            'tags' => 'array',
            'is_walk_in' => 'boolean',
        ];
    }
}
