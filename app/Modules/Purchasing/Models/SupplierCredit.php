<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\SupplierCreditFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A supplier credit note (F7.7) —
 * created by an RMA's Credited outcome
 * only (no manual creation in F7.7).
 * It reduces the payable: the F7.4
 * resolver nets the invoice's
 * outstanding off it, the same way the
 * F7.5 returns do.
 *
 * @property int $id
 * @property int $business_id
 * @property int $supplier_id
 * @property int|null $purchase_invoice_id
 * @property int|null $supplier_rma_id
 * @property string $document_number
 * @property string $amount
 * @property string $currency
 * @property string|null $posted_at
 * @property int|null $created_by
 */
#[Fillable(['business_id', 'supplier_id', 'purchase_invoice_id', 'supplier_rma_id', 'document_number', 'amount', 'currency', 'posted_at', 'created_by'])]
final class SupplierCredit extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<SupplierCreditFactory> */
    use HasFactory;

    protected static function newFactory(): SupplierCreditFactory
    {
        return SupplierCreditFactory::new();
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'posted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<PurchaseInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    /** @return BelongsTo<SupplierRma, $this> */
    public function rma(): BelongsTo
    {
        return $this->belongsTo(SupplierRma::class, 'supplier_rma_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
