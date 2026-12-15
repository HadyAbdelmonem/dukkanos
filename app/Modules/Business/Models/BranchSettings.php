<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One branch setting (F2.3). Key-value rows; keys are registered by
 * the features that need them (`config/branch_settings.php` —
 * currently only `timezone`). One value per branch+key.
 *
 * @property int $id
 * @property int $branch_id
 * @property string $setting_key
 * @property string|null $setting_value
 */
#[Fillable(['branch_id', 'setting_key', 'setting_value'])]
final class BranchSettings extends Model
{
    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
