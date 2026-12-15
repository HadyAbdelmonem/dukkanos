<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Business\Support\RoleTemplates;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A role inside one business (F2.4). Five templates are seeded per
 * business; owners can add custom roles. Names are unique per
 * business, not globally.
 *
 * @property int $id
 * @property int $business_id
 * @property string $name
 * @property string $template
 */
#[Fillable(['business_id', 'name', 'template'])]
final class Role extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    /**
     * The factory for this model. Set explicitly because the model lives
     * in the Business module (see Business::newFactory()).
     */
    protected static function newFactory(): RoleFactory
    {
        return RoleFactory::new();
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsToMany<Permission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions', 'role_id', 'permission_id')
            ->withTimestamps();
    }

    /** @return HasMany<MemberRole, $this> */
    public function memberRoles(): HasMany
    {
        return $this->hasMany(MemberRole::class);
    }

    /** Templates can have permissions edited, but never be deleted or renamed. */
    public function isTemplate(): bool
    {
        return $this->template !== RoleTemplates::TEMPLATE_CUSTOM;
    }

    public function isOwnerTemplate(): bool
    {
        return $this->template === RoleTemplates::TEMPLATE_OWNER;
    }
}
