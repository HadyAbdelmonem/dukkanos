<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A warranty card (F8.15) — basic pilot warranty registration
 * linked to a customer, a posted sales invoice line and a product,
 * with the serial/lot when available, the coverage dates and the
 * terms. The stored status is only active / voided; expiry is
 * computed from the coverage end date, never stored. A warranty
 * posts no journal and moves no stock.
 *
 * @property int $id
 * @property int $business_id
 * @property int $customer_id
 * @property int $sales_invoice_id
 * @property int $sales_invoice_line_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property string $warranty_number
 * @property string|null $serial_number
 * @property string|null $lot_number
 * @property Carbon $coverage_start_date
 * @property Carbon $coverage_end_date
 * @property string|null $terms
 * @property string $status
 * @property int|null $created_by
 * @property int|null $voided_by
 * @property Carbon|null $voided_at
 * @property string|null $void_reason
 */
#[Fillable(['business_id', 'customer_id', 'sales_invoice_id', 'sales_invoice_line_id', 'product_id', 'variant_id', 'warranty_number', 'serial_number', 'lot_number', 'coverage_start_date', 'coverage_end_date', 'terms', 'status', 'created_by', 'voided_by', 'voided_at', 'void_reason'])]
final class Warranty extends Model
{
    use BelongsToBusiness;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_VOIDED = 'voided';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_VOIDED,
    ];

    protected function casts(): array
    {
        return [
            'coverage_start_date' => 'date',
            'coverage_end_date' => 'date',
            'voided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<SalesInvoice, $this> */
    public function salesInvoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class);
    }

    /** @return BelongsTo<SalesInvoiceLine, $this> */
    public function salesInvoiceLine(): BelongsTo
    {
        return $this->belongsTo(SalesInvoiceLine::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<WarrantyClaim, $this> */
    public function claims(): HasMany
    {
        return $this->hasMany(WarrantyClaim::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isVoided(): bool
    {
        return $this->status === self::STATUS_VOIDED;
    }

    /** Expired means the coverage end date has passed — computed, never stored. */
    public function isExpired(): bool
    {
        return $this->coverage_end_date->isPast();
    }
}
