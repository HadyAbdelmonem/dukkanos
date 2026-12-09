<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Business\Models\Business;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A product category (F3.1). Hierarchical via `parent_id`; archived
 * via `status`, never hard-deleted. A category cannot be archived
 * while it has active children or any products (enforced by
 * `ArchiveCategoryAction`), and its parent must be in the same
 * business with no cycles (enforced by the create/update Actions).
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $parent_id
 * @property string $name_ar
 * @property string|null $name_en
 * @property string $status
 * @property int $children_count
 * @property int $products_count
 */
#[Fillable(['business_id', 'parent_id', 'name_ar', 'name_en', 'status'])]
final class Category extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    protected static function newFactory(): CategoryFactory
    {
        return CategoryFactory::new();
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<Category, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** @param  Builder<Category>  $query */
    public function scopeActive($query): void
    {
        $query->where('status', self::STATUS_ACTIVE);
    }

    public function isArchived(): bool
    {
        return $this->status === self::STATUS_ARCHIVED;
    }

    /**
     * The ancestor chain, nearest parent first. Used by the cycle
     * check (a category may not take one of its own descendants
     * as its parent).
     *
     * @return array<int, Category>
     */
    public function ancestors(): array
    {
        $ancestors = [];
        $seen = [];
        $current = $this->parent;

        while ($current !== null && ! in_array($current->getKey(), $seen, true)) {
            $seen[] = $current->getKey();
            $ancestors[] = $current;
            $current = $current->parent;
        }

        return $ancestors;
    }
}
