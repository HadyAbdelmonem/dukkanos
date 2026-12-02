<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Parties\Models\Supplier;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\SupplierProductCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A supplier's own product code + name for a product (F3.4
 * code, F3.5 name). The code is searchable (exact lookup +
 * search_text) and is how a supplier's catalogue — and later
 * a supplier invoice (F7) — maps onto our products.
 *
 * @property int $id
 * @property int $business_id
 * @property int $product_id
 * @property int|null $supplier_id
 * @property string $supplier_code
 * @property string|null $supplier_name
 */
#[Fillable(['business_id', 'product_id', 'supplier_id', 'supplier_code', 'supplier_name'])]
final class SupplierProductCode extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<SupplierProductCodeFactory> */
    use HasFactory;

    protected static function newFactory(): SupplierProductCodeFactory
    {
        return SupplierProductCodeFactory::new();
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
