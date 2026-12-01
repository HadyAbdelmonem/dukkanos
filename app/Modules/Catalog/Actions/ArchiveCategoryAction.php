<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Category;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Archive a category (F3.1). Refuses when the category has active
 * children or any products — archive cascades nothing (same
 * "refuse, don't cascade" stance as the last-active-branch rule).
 */
final class ArchiveCategoryAction extends Action
{
    protected function handle(mixed ...$args): Category
    {
        /** @var Category $category */
        /** @var User $actor */
        [$category, $actor] = $args;

        if ($category->children()->active()->exists()) {
            throw ValidationException::withMessages([
                'category' => trans('catalog.category_has_children'),
            ]);
        }

        if ($category->products()->exists()) {
            throw ValidationException::withMessages([
                'category' => trans('catalog.category_has_products'),
            ]);
        }

        $category->update(['status' => Category::STATUS_ARCHIVED]);

        AuditLogger::record('categories.archived', $category, [
            'status' => ['old' => Category::STATUS_ACTIVE, 'new' => Category::STATUS_ARCHIVED],
        ], $actor, $category->business_id);

        return $category;
    }
}
