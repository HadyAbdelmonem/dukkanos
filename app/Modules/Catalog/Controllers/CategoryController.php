<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\ArchiveCategoryAction;
use App\Modules\Catalog\Actions\CreateCategoryAction;
use App\Modules\Catalog\Actions\UpdateCategoryAction;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Requests\CreateCategoryRequest;
use App\Modules\Catalog\Requests\UpdateCategoryRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Category screens (F3.1). Categories are always resolved through
 * their business, which is itself resolved through the user's
 * active memberships — a foreign business or category id 404s
 * before any policy runs.
 */
final class CategoryController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [Category::class, $business]);

        $rows = Category::query()
            ->where('business_id', $business->getKey())
            ->when($request->query('q'), function ($query, $q): void {
                $term = '%'.trim((string) $q).'%';
                $query->where(fn ($inner) => $inner
                    ->where('name_ar', 'like', $term)
                    ->orWhere('name_en', 'like', $term));
            })
            ->withCount('children')
            ->withCount('products')
            ->with('parent:id,name_ar')
            ->orderBy('parent_id')
            ->orderBy('name_ar')
            ->paginate(15)
            ->withQueryString();

        // Tree depth from one id→parent map (Batch D indentation).
        $parentById = Category::query()
            ->where('business_id', $business->getKey())
            ->pluck('parent_id', 'id')
            ->all();
        $depthOf = function (Category $category) use ($parentById): int {
            $depth = 0;
            $parentId = $category->parent_id;
            while ($parentId !== null && array_key_exists($parentId, $parentById) && $depth < 10) {
                $depth++;
                $parentId = $parentById[$parentId];
            }

            return $depth;
        };

        $parents = Category::query()
            ->where('business_id', $business->getKey())
            ->active()
            ->orderBy('name_ar')
            ->get(['id', 'name_ar']);

        return Inertia::render('Catalog/Categories/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'categories' => $rows->through(fn (Category $category) => [
                'id' => $category->getKey(),
                'parent_id' => $category->parent_id,
                'parent_name' => $category->parent?->name_ar,
                'depth' => $depthOf($category),
                'name_ar' => $category->name_ar,
                'name_en' => $category->name_en,
                'status' => $category->status,
                'children_count' => $category->children_count,
                'products_count' => $category->products_count,
            ]),
            'parents' => $parents,
            'filters' => ['q' => $request->query('q')],
        ]);
    }

    public function store(
        int $business,
        CreateCategoryRequest $request,
        CreateCategoryAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('create', [Category::class, $business]);

        $action($business, $request->validated(), $this->user());

        return redirect()->route('businesses.categories.index', $business)
            ->with('success', trans('catalog.category_created'));
    }

    public function edit(int $business, int $category): Response
    {
        $business = $this->accessibleBusiness($business);
        $category = $this->categoryOf($business, $category);

        Gate::authorize('update', $category);

        $parents = Category::query()
            ->where('business_id', $business->getKey())
            ->where('id', '!=', $category->getKey())
            ->active()
            ->orderBy('name_ar')
            ->get(['id', 'name_ar']);

        return Inertia::render('Catalog/Categories/Edit', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'category' => [
                'id' => $category->getKey(),
                'name_ar' => $category->name_ar,
                'name_en' => $category->name_en,
                'parent_id' => $category->parent_id,
                'status' => $category->status,
            ],
            'parents' => $parents,
        ]);
    }

    public function update(
        int $business,
        int $category,
        UpdateCategoryRequest $request,
        UpdateCategoryAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $category = $this->categoryOf($business, $category);

        Gate::authorize('update', $category);

        $action($category, $request->validated(), $this->user());

        return redirect()->route('businesses.categories.index', $business)
            ->with('success', trans('catalog.category_updated'));
    }

    public function archive(
        int $business,
        int $category,
        ArchiveCategoryAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $category = $this->categoryOf($business, $category);

        Gate::authorize('archive', $category);

        $action($category, $this->user());

        return redirect()->route('businesses.categories.index', $business)
            ->with('success', trans('catalog.category_archived'));
    }

    private function categoryOf(Business $business, int $id): Category
    {
        return Category::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);
    }
}
