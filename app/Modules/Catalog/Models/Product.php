<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A catalog product (F3.1). `search_text` is a normalised,
 * index-only column maintained by the create/update Actions
 * (see `ProductSearchTextService`); display text is never
 * normalised. `default_supplier_id` is a real FK to
 * `suppliers` since F5.2.
 *
 * @property int $id
 * @property int $business_id
 * @property int $category_id
 * @property int|null $brand_id
 * @property string $name_ar
 * @property string|null $name_en
 * @property string|null $search_text
 * @property string $sku
 * @property string|null $barcode
 * @property string $product_type
 * @property string $status
 * @property string $minimum_stock
 * @property string $reorder_quantity
 * @property int|null $default_supplier_id
 * @property string $weight_kg
 * @property string $volume_m3
 */
#[Fillable(['business_id', 'category_id', 'brand_id', 'name_ar', 'name_en', 'search_text', 'sku', 'barcode', 'product_type', 'status', 'tax_class', 'scale_item_code', 'minimum_stock', 'reorder_quantity', 'default_supplier_id', 'weight_kg', 'volume_m3'])]
final class Product extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    public const TYPE_STOCK = 'stock';

    public const TYPE_SERVICE = 'service';

    public const TYPE_VARIANT = 'variant';

    public const TYPES = [
        self::TYPE_STOCK,
        self::TYPE_SERVICE,
        self::TYPE_VARIANT,
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    protected static function newFactory(): ProductFactory
    {
        return ProductFactory::new();
    }

    protected function casts(): array
    {
        return [
            'weight_kg' => 'decimal:3',
            'volume_m3' => 'decimal:6',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /** @return HasMany<ProductAttribute, $this> */
    public function attributes(): HasMany
    {
        return $this->hasMany(ProductAttribute::class);
    }

    /** @return HasMany<ProductAlias, $this> */
    public function aliases(): HasMany
    {
        return $this->hasMany(ProductAlias::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function defaultSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'default_supplier_id');
    }

    /** @return HasMany<SupplierProductCode, $this> */
    public function supplierCodes(): HasMany
    {
        return $this->hasMany(SupplierProductCode::class);
    }

    /** @return HasMany<ProductUnit, $this> */
    public function productUnits(): HasMany
    {
        return $this->hasMany(ProductUnit::class);
    }

    /**
     * The product's base unit row, or null when no unit is
     * assigned yet.
     */
    public function baseUnit(): ?ProductUnit
    {
        return $this->productUnits()->where('unit_role', ProductUnit::ROLE_BASE)->first();
    }

    /** @param  Builder<Product>  $query */
    public function scopeActive($query): void
    {
        $query->where('status', self::STATUS_ACTIVE);
    }

    public function isArchived(): bool
    {
        return $this->status === self::STATUS_ARCHIVED;
    }

    public function isVariantType(): bool
    {
        return $this->product_type === self::TYPE_VARIANT;
    }
}
