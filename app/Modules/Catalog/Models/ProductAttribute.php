<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use Database\Factories\ProductAttributeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A flexible attribute of a product (F3.1). `attribute_value` is
 * stored as a string and validated per `attribute_type` (see
 * `AttributeValueValidator`). `options` holds the allowed values
 * for `select` attributes and is null for every other type.
 *
 * @property int $id
 * @property int $product_id
 * @property string $attribute_name
 * @property string $attribute_type
 * @property string $attribute_value
 * @property array<int, string>|null $options
 */
#[Fillable(['product_id', 'attribute_name', 'attribute_type', 'attribute_value', 'options'])]
final class ProductAttribute extends Model
{
    /** @use HasFactory<ProductAttributeFactory> */
    use HasFactory;

    public const TYPE_TEXT = 'text';

    public const TYPE_NUMBER = 'number';

    public const TYPE_BOOLEAN = 'boolean';

    public const TYPE_SELECT = 'select';

    public const TYPE_DATE = 'date';

    public const TYPES = [
        self::TYPE_TEXT,
        self::TYPE_NUMBER,
        self::TYPE_BOOLEAN,
        self::TYPE_SELECT,
        self::TYPE_DATE,
    ];

    protected static function newFactory(): ProductAttributeFactory
    {
        return ProductAttributeFactory::new();
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['options' => 'array'];
    }
}
