<?php

declare(strict_types=1);

namespace App\Modules\Projects\Models;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One BOQ line (F15.2): the contracted item, its quantity and
 * its unit price. The delivered quantity is COMPUTED from the
 * posted invoices (ProjectFulfillmentService), never stored —
 * the ledger can never drift from the invoices. A line with no
 * product is a service item: it can never be fulfilled by an
 * invoice and is excluded from the fulfillment totals (D4).
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $product_id
 * @property string $description
 * @property int|null $unit_id
 * @property string $quantity
 * @property string $unit_price
 * @property int $sort_order
 */
final class ProjectBoqLine extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'project_id',
        'product_id',
        'description',
        'unit_id',
        'quantity',
        'unit_price',
        'sort_order',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'quantity' => 'decimal:3',
        'unit_price' => 'decimal:4',
    ];

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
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
}
