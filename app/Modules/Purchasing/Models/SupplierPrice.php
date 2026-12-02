<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\SupplierPriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A supplier's OFFERED price for a product
 * (F7.6) — a quote, not a price paid.
 * `verified` marks a staff-confirmed
 * quote. `price` is per the unit when one
 * is given, per base unit otherwise.
 * Invoice prices (the history) live on
 * the purchase invoice lines and are
 * never mixed into the quote averages.
 *
 * @property int $id
 * @property int $business_id
 * @property int $supplier_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int|null $unit_id
 * @property string $price
 * @property string $currency
 * @property bool $verified
 * @property Carbon|null $valid_from
 * @property Carbon|null $valid_until
 * @property string $source
 * @property int|null $created_by
 */
#[Fillable(['business_id', 'supplier_id', 'product_id', 'variant_id', 'unit_id', 'price', 'currency', 'verified', 'valid_from', 'valid_until', 'source', 'created_by'])]
final class SupplierPrice extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<SupplierPriceFactory> */
    use HasFactory;

    protected static function newFactory(): SupplierPriceFactory
    {
        return SupplierPriceFactory::new();
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:4',
            'verified' => 'boolean',
            'valid_from' => 'date',
            'valid_until' => 'date',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isCurrent(): bool
    {
        $today = now()->toDateString();

        return ($this->valid_from === null || $this->valid_from->toDateString() <= $today)
            && ($this->valid_until === null || $this->valid_until->toDateString() >= $today);
    }
}
