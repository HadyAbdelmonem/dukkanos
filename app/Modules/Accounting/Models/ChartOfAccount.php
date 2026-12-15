<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One GL account in a business's chart (F4.1).
 * The tree rolls up by `account_type`; the
 * `normal_balance` is the posting side and is
 * set explicitly per account (a revenue account
 * such as Sales Returns normally debits).
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $parent_id
 * @property string $code
 * @property string $name_ar
 * @property string|null $name_en
 * @property string $account_type
 * @property string $normal_balance
 * @property bool $is_system
 * @property bool $is_active
 */
#[Fillable(['business_id', 'parent_id', 'code', 'name_ar', 'name_en', 'account_type', 'normal_balance', 'is_system', 'is_active'])]
final class ChartOfAccount extends Model
{
    public const TYPE_ASSET = 'asset';

    public const TYPE_LIABILITY = 'liability';

    public const TYPE_EQUITY = 'equity';

    public const TYPE_REVENUE = 'revenue';

    public const TYPE_EXPENSE = 'expense';

    public const TYPES = [
        self::TYPE_ASSET,
        self::TYPE_LIABILITY,
        self::TYPE_EQUITY,
        self::TYPE_REVENUE,
        self::TYPE_EXPENSE,
    ];

    public const NORMAL_DEBIT = 'debit';

    public const NORMAL_CREDIT = 'credit';

    public const NORMAL_BALANCES = [
        self::NORMAL_DEBIT,
        self::NORMAL_CREDIT,
    ];

    protected $casts = [
        'is_system' => 'boolean',
        'is_active' => 'boolean',
    ];

    /** @return BelongsTo<ChartOfAccount, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<ChartOfAccount, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('code');
    }
}
