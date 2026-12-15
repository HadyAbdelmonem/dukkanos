<?php

declare(strict_types=1);

namespace App\Modules\LandedCost\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One cost component of a landed-cost document (F14.5):
 * a type (freight, customs, clearing, insurance, other)
 * and a base-currency amount. The document total is the
 * sum of its components.
 *
 * @property int $id
 * @property int $landed_cost_document_id
 * @property string $component_type
 * @property string $amount
 * @property string|null $description
 */
final class LandedCostComponent extends Model
{
    protected $fillable = [
        'landed_cost_document_id',
        'component_type',
        'amount',
        'description',
    ];

    protected $casts = [
        'amount' => 'decimal:4',
    ];

    /** @return BelongsTo<LandedCostDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LandedCostDocument::class, 'landed_cost_document_id');
    }
}
