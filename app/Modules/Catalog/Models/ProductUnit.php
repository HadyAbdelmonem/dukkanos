<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use Database\Factories\ProductUnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One unit assigned to one product (F3.2). `conversion_factor` is
 * how many BASE units one of this unit equals; the base unit's own
 * factor is exactly 1. Child table: scoped via its parent product
 * (F2.5 rule) — never queried without going through the product.
 *
 * @property int $id
 * @property int $product_id
 * @property int $unit_id
 * @property string $unit_role
 * @property string $conversion_factor
 * @property string|null $barcode
 */
#[Fillable(['product_id', 'unit_id', 'unit_role', 'conversion_factor', 'barcode'])]
final class ProductUnit extends Model
{
    /** @use HasFactory<ProductUnitFactory> */
    use HasFactory;

    public const ROLE_BASE = 'base';

    public const ROLE_SELLING = 'selling';

    public const ROLE_PURCHASING = 'purchasing';

    public const ROLES = [
        self::ROLE_BASE,
        self::ROLE_SELLING,
        self::ROLE_PURCHASING,
    ];

    /**
     * Factors are DECIMAL(18,8) strings on MySQL but sqlite returns
     * them as int/float — the cast keeps the value a scale-8 string
     * on both drivers (the F2.9 sqlite-decimal lesson).
     *
     * @var array<string, string>
     */
    protected $casts = [
        'conversion_factor' => 'decimal:8',
    ];

    protected static function newFactory(): ProductUnitFactory
    {
        return ProductUnitFactory::new();
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function isBase(): bool
    {
        return $this->unit_role === self::ROLE_BASE;
    }
}
