<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use Database\Factories\PermissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One entry of the global permission catalog (F2.4). The catalog
 * has no business_id: the same names exist for every business, and
 * each business's roles pick a subset. The canonical list lives in
 * RoleTemplates::catalog().
 *
 * @property int $id
 * @property string $name
 * @property string $scope
 * @property string|null $description
 */
#[Fillable(['name', 'scope', 'description'])]
final class Permission extends Model
{
    /** @use HasFactory<PermissionFactory> */
    use HasFactory;

    public const SCOPE_TENANT = 'tenant';

    public const SCOPE_BRANCH = 'branch';

    public const SCOPE_WAREHOUSE = 'warehouse';

    public const SCOPE_CASH_ACCOUNT = 'cash_account';

    /**
     * The factory for this model. Set explicitly because the model lives
     * in the Business module (see Business::newFactory()).
     */
    protected static function newFactory(): PermissionFactory
    {
        return PermissionFactory::new();
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permissions', 'permission_id', 'role_id')
            ->withTimestamps();
    }
}
