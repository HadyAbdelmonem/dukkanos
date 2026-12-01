<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use Database\Factories\MemberRoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One role assignment with scopes (F2.4). A NULL scope id means
 * "all of that dimension in this business"; a set id restricts the
 * assignment to that branch / warehouse / cash account (see
 * PermissionService).
 *
 * @property int $id
 * @property int $business_member_id
 * @property int $role_id
 * @property int|null $branch_id
 * @property int|null $warehouse_id
 * @property int|null $cash_account_id
 */
#[Fillable(['business_member_id', 'role_id', 'branch_id', 'warehouse_id', 'cash_account_id'])]
final class MemberRole extends Model
{
    /** @use HasFactory<MemberRoleFactory> */
    use HasFactory;

    /**
     * The factory for this model. Set explicitly because the model lives
     * in the Business module (see Business::newFactory()).
     */
    protected static function newFactory(): MemberRoleFactory
    {
        return MemberRoleFactory::new();
    }

    /** @return BelongsTo<BusinessMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(BusinessMember::class, 'business_member_id');
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }
}
