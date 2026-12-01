<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A product relationship (F3.11): "related is [type]
 * of product". The five types are data, not behaviour
 * — the POS (F16.1) labels the suggestion with the
 * type and the cashier picks manually; nothing here
 * auto-replaces anything.
 *
 * @property int $id
 * @property int $business_id
 * @property int $product_id
 * @property int $related_product_id
 * @property string $type
 * @property int|null $created_by
 */
#[Fillable(['business_id', 'product_id', 'related_product_id', 'type', 'created_by'])]
final class ProductRelationship extends Model
{
    public const TYPE_SUBSTITUTE = 'substitute';

    public const TYPE_COMPLEMENT = 'complement';

    public const TYPE_ACCESSORY = 'accessory';

    public const TYPE_COMPATIBLE = 'compatible';

    public const TYPE_UPGRADE = 'upgrade';

    public const TYPES = [
        self::TYPE_SUBSTITUTE,
        self::TYPE_COMPLEMENT,
        self::TYPE_ACCESSORY,
        self::TYPE_COMPATIBLE,
        self::TYPE_UPGRADE,
    ];

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function relatedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'related_product_id');
    }
}
