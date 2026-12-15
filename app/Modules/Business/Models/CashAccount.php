<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\CashAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Cash account (F2.9). Minimal master data: identity, scope and
 * the recorded opening balance. The movement ledger (F5.7),
 * transfers (F5.8) and reconciliation (F5.9) arrive with Phase 5;
 * until then the balance shown is the opening balance and the
 * ledger is honestly empty.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $branch_id
 * @property string $name_ar
 * @property string $name_en
 * @property string $type
 * @property string $currency
 * @property string $status
 * @property string|null $masked_identifier
 * @property string $opening_balance
 * @property string|null $opening_date
 * @property string $reconciliation_policy
 * @property bool $overdraft_allowed
 * @property array<int, string>|null $allowed_methods
 */
#[Fillable(['business_id', 'branch_id', 'name_ar', 'name_en', 'type', 'currency', 'status', 'masked_identifier', 'opening_balance', 'opening_date', 'reconciliation_policy', 'overdraft_allowed', 'allowed_methods'])]
final class CashAccount extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<CashAccountFactory> */
    use HasFactory;

    use SoftDeletes;

    public const TYPE_CASHBOX = 'cashbox';

    public const TYPE_BANK = 'bank';

    public const TYPE_INSTAPAY = 'instapay';

    public const TYPE_VODAFONE_CASH = 'vodafone_cash';

    public const TYPE_WALLET = 'wallet';

    public const TYPE_CARD_CLEARING = 'card_clearing';

    public const TYPE_CUSTODY = 'custody';

    public const TYPES = [
        self::TYPE_CASHBOX,
        self::TYPE_BANK,
        self::TYPE_INSTAPAY,
        self::TYPE_VODAFONE_CASH,
        self::TYPE_WALLET,
        self::TYPE_CARD_CLEARING,
        self::TYPE_CUSTODY,
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_FROZEN = 'frozen';

    public const STATUS_ARCHIVED = 'archived';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_FROZEN,
        self::STATUS_ARCHIVED,
    ];

    protected static function newFactory(): CashAccountFactory
    {
        return CashAccountFactory::new();
    }

    public const RECONCILIATION_NONE = 'none';

    public const RECONCILIATION_STATEMENT = 'statement';

    public const RECONCILIATION_COUNTED = 'counted';

    public const RECONCILIATION_POLICIES = [
        self::RECONCILIATION_NONE,
        self::RECONCILIATION_STATEMENT,
        self::RECONCILIATION_COUNTED,
    ];

    /** @var array<string, string> */
    protected $casts = [
        'overdraft_allowed' => 'boolean',
        'allowed_methods' => 'array',
        'opening_balance' => 'decimal:4',
    ];

    /** @return BelongsToMany<User, $this> */
    public function assignedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'cash_account_users');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
