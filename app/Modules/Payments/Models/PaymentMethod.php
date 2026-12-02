<?php

declare(strict_types=1);

namespace App\Modules\Payments\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\PaymentMethodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Payment method (F5.5). A configurable
 * method with its display name, icon and
 * color, active state, allowed transaction
 * types, default destination account,
 * allowed destination accounts, branch
 * restrictions, required reference/attachment
 * flags, split eligibility, and whether
 * recording it is manual staff entry (E5.2).
 *
 * @property int $id
 * @property int $business_id
 * @property string $code
 * @property string $name_ar
 * @property string $name_en
 * @property string|null $icon
 * @property string|null $color
 * @property bool $is_active
 * @property array<int, string>|null $allowed_transaction_types
 * @property int|null $default_account_id
 * @property bool $requires_reference
 * @property bool $requires_attachment
 * @property bool $split_eligible
 * @property bool $is_manual_entry
 * @property array<int, int>|null $branch_ids
 */
#[Fillable(['business_id', 'code', 'name_ar', 'name_en', 'icon', 'color', 'is_active', 'allowed_transaction_types', 'default_account_id', 'requires_reference', 'requires_attachment', 'split_eligible', 'is_manual_entry', 'branch_ids'])]
final class PaymentMethod extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<PaymentMethodFactory> */
    use HasFactory;

    public const TRANSACTION_SALE = 'sale';

    public const TRANSACTION_RECEIPT = 'receipt';

    public const TRANSACTION_PAYMENT = 'payment';

    public const TRANSACTION_REFUND = 'refund';

    public const TRANSACTION_TRANSFER = 'transfer';

    public const TRANSACTION_TYPES = [
        self::TRANSACTION_SALE,
        self::TRANSACTION_RECEIPT,
        self::TRANSACTION_PAYMENT,
        self::TRANSACTION_REFUND,
        self::TRANSACTION_TRANSFER,
    ];

    /** @var array<string, string> */
    protected $casts = [
        'is_active' => 'boolean',
        'allowed_transaction_types' => 'array',
        'requires_reference' => 'boolean',
        'requires_attachment' => 'boolean',
        'split_eligible' => 'boolean',
        'is_manual_entry' => 'boolean',
        'branch_ids' => 'array',
    ];

    protected static function newFactory(): PaymentMethodFactory
    {
        return PaymentMethodFactory::new();
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function defaultAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'default_account_id');
    }

    /** @return BelongsToMany<CashAccount, $this> */
    public function allowedAccounts(): BelongsToMany
    {
        return $this->belongsToMany(CashAccount::class, 'payment_method_accounts');
    }
}
