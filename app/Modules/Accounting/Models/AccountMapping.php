<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One system-role → GL account mapping (F4.2).
 * The `system_role` is a key from
 * `SystemAccountRole::roles()` — never a free
 * string, never a hardcoded account id.
 *
 * @property int $id
 * @property int $business_id
 * @property string $system_role
 * @property int $gl_account_id
 */
#[Fillable(['business_id', 'system_role', 'gl_account_id'])]
final class AccountMapping extends Model
{
    /** @return BelongsTo<ChartOfAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'gl_account_id');
    }
}
