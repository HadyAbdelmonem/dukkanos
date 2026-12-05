<?php

declare(strict_types=1);

namespace App\Modules\LandedCost\Models;

use App\Modules\Purchasing\Models\PurchaseReceipt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One receipt linked to a landed-cost document (F14.5).
 *
 * @property int $id
 * @property int $landed_cost_document_id
 * @property int $purchase_receipt_id
 */
final class LandedCostDocumentReceipt extends Model
{
    protected $fillable = [
        'landed_cost_document_id',
        'purchase_receipt_id',
    ];

    /** @return BelongsTo<LandedCostDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LandedCostDocument::class, 'landed_cost_document_id');
    }

    /** @return BelongsTo<PurchaseReceipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(PurchaseReceipt::class, 'purchase_receipt_id');
    }
}
