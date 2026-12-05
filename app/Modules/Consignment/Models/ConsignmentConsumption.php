<?php

declare(strict_types=1);

namespace App\Modules\Consignment\Models;

use App\Modules\Sales\Models\SalesInvoiceLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One FIFO draw of a consignment lot by a sales invoice
 * line (F15.3): the quantity taken from the lot and the
 * agreed unit cost it was taken at. The payable for the
 * sale is the sum of its consumptions, and a customer
 * return restores the lots through these records.
 *
 * @property int $id
 * @property int $sales_invoice_line_id
 * @property int $consignment_receipt_line_id
 * @property string $quantity
 * @property string $agreed_unit_cost
 */
final class ConsignmentConsumption extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'sales_invoice_line_id',
        'consignment_receipt_line_id',
        'quantity',
        'agreed_unit_cost',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'quantity' => 'decimal:3',
        'agreed_unit_cost' => 'decimal:4',
    ];

    /** @return BelongsTo<SalesInvoiceLine, $this> */
    public function salesInvoiceLine(): BelongsTo
    {
        return $this->belongsTo(SalesInvoiceLine::class, 'sales_invoice_line_id');
    }

    /** @return BelongsTo<ConsignmentReceiptLine, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(ConsignmentReceiptLine::class, 'consignment_receipt_line_id');
    }
}
