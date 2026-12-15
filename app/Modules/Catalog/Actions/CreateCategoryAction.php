<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Category;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Create a category under a business (F3.1). The parent, when
 * given, must belong to the same business. A new category has no
 * descendants, so no cycle is possible on create.
 *
 * @param  array{name_ar: string, name_en?: string|null, parent_id?: int|null}  $data
 */
final class CreateCategoryAction extends Action
{
    protected function handle(mixed ...$args): Category
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $parentId = $data['parent_id'] ?? null;

        if ($parentId !== null) {
            $parent = Category::query()
                ->where('business_id', $business->getKey())
                ->find($parentId);

            if ($parent === null) {
                throw ValidationException::withMessages([
                    'parent_id' => trans('catalog.category_parent_not_found'),
                ]);
            }
        }

        $category = Category::create([
            'business_id' => $business->getKey(),
            'parent_id' => $parentId,
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'] ?? null,
            'status' => Category::STATUS_ACTIVE,
        ]);

        AuditLogger::record('categories.created', $category, [], $actor, $business->getKey());

        return $category;
    }
}
