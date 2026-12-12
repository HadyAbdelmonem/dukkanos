<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\ProductSearchTextService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Update a category (F3.1). A new parent must belong to the same
 * business and must not be the category itself or one of its
 * descendants (cycle check). Renaming a category rebuilds the
 * search text of every product under it (directly or via a
 * descendant category).
 *
 * @param  array{name_ar?: string, name_en?: string|null, parent_id?: int|null, status?: string}  $data
 */
final class UpdateCategoryAction extends Action
{
    protected function handle(mixed ...$args): Category
    {
        /** @var Category $category */
        /** @var User $actor */
        [$category, $data, $actor] = $args;

        $before = $category->only(['name_ar', 'name_en', 'parent_id', 'status']);

        if (array_key_exists('parent_id', $data)) {
            $parentId = $data['parent_id'];

            if ($parentId !== null) {
                if ((int) $parentId === $category->getKey()) {
                    throw ValidationException::withMessages([
                        'parent_id' => trans('catalog.category_parent_cycle'),
                    ]);
                }

                $parent = Category::query()
                    ->where('business_id', $category->business_id)
                    ->find($parentId);

                if ($parent === null) {
                    throw ValidationException::withMessages([
                        'parent_id' => trans('catalog.category_parent_not_found'),
                    ]);
                }

                foreach ($parent->ancestors() as $ancestor) {
                    if ($ancestor->getKey() === $category->getKey()) {
                        throw ValidationException::withMessages([
                            'parent_id' => trans('catalog.category_parent_cycle'),
                        ]);
                    }
                }
            }
        }

        $targetName = $data['name_ar'] ?? $category->name_ar;
        $targetParentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $category->parent_id;
        $parentChanged = ($targetParentId === null ? null : (int) $targetParentId) !== $category->parent_id;

        if (($targetName !== $category->name_ar || $parentChanged)
            && Category::query()
                ->where('business_id', $category->business_id)
                ->where('parent_id', $targetParentId)
                ->where('name_ar', $targetName)
                ->whereKeyNot($category->getKey())
                ->exists()) {
            throw ValidationException::withMessages([
                'name_ar' => trans('catalog.category_duplicate_name'),
            ]);
        }

        $nameChanged = isset($data['name_ar']) && $data['name_ar'] !== $category->name_ar
            || isset($data['name_en']) && $data['name_en'] !== $category->name_en;

        $category->update(array_filter([
            'name_ar' => $data['name_ar'] ?? null,
            'name_en' => $data['name_en'] ?? null,
            'parent_id' => $targetParentId,
            'status' => $data['status'] ?? null,
        ], fn ($v, $k) => array_key_exists($k, $data), ARRAY_FILTER_USE_BOTH));

        if ($nameChanged || $parentChanged) {
            $this->rebuildProducts($category);
        }

        $after = $category->fresh()->only(['name_ar', 'name_en', 'parent_id', 'status']);
        $changes = [];
        foreach ($after as $field => $new) {
            if ($before[$field] !== $new) {
                $changes[$field] = ['old' => $before[$field], 'new' => $new];
            }
        }

        AuditLogger::record('categories.updated', $category, $changes, $actor, $category->business_id);

        return $category;
    }

    /**
     * Rebuild the search text of every product in this category or
     * any of its descendant categories.
     */
    private function rebuildProducts(Category $category): void
    {
        $ids = [$category->getKey()];
        $queue = [$category->getKey()];

        while ($queue !== []) {
            $parentId = array_shift($queue);
            $children = Category::query()->where('parent_id', $parentId)->pluck('id')->all();
            foreach ($children as $childId) {
                $ids[] = $childId;
                $queue[] = $childId;
            }
        }

        $service = app(ProductSearchTextService::class);

        foreach (Product::query()->where('business_id', $category->business_id)->whereIn('category_id', $ids)->get() as $product) {
            $service->rebuild($product);
        }
    }
}
