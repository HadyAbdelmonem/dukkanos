<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use Database\Factories\ProductAliasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A search alias of a product (F3.1). `alias` is stored normalised
 * (see `ArabicNormalizer`). An alias must point to exactly one
 * product per business (enforced in the Action).
 *
 * @property int $id
 * @property int $product_id
 * @property string $alias
 */
#[Fillable(['product_id', 'alias'])]
final class ProductAlias extends Model
{
    /** @use HasFactory<ProductAliasFactory> */
    use HasFactory;

    protected static function newFactory(): ProductAliasFactory
    {
        return ProductAliasFactory::new();
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
