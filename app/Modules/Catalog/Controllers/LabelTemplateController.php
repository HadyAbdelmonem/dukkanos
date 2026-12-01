<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\LabelTemplate;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\SeedDefaultLabelTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Label templates (F3.8): per-business sizes + which
 * fields a label shows. A business always keeps at
 * least one template, and the default can only move —
 * deleting the default is refused.
 */
final class LabelTemplateController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('printLabels', [Product::class, $business]);
        app(SeedDefaultLabelTemplates::class)->for($business);

        $templates = LabelTemplate::query()
            ->where('business_id', $business->getKey())
            ->orderBy('name')
            ->get()
            ->map(fn (LabelTemplate $t) => [
                'id' => $t->getKey(),
                'name' => $t->name,
                'width_mm' => $t->width_mm,
                'height_mm' => $t->height_mm,
                'columns' => $t->columns,
                'show_name' => $t->show_name,
                'show_price' => $t->show_price,
                'show_sku' => $t->show_sku,
                'is_default' => $t->is_default,
            ])->all();

        return Inertia::render('Catalog/Labels/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'templates' => $templates,
        ]);
    }

    public function store(int $business, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('printLabels', [Product::class, $business]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'width_mm' => ['required', 'numeric', 'min:20', 'max:210'],
            'height_mm' => ['required', 'numeric', 'min:10', 'max:297'],
            'columns' => ['required', 'integer', 'min:1', 'max:10'],
            'show_name' => ['nullable', 'boolean'],
            'show_price' => ['nullable', 'boolean'],
            'show_sku' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $data = array_merge($validated, ['business_id' => $business->getKey()]);

        if (($validated['is_default'] ?? false) === true) {
            LabelTemplate::query()
                ->where('business_id', $business->getKey())
                ->update(['is_default' => false]);
        }

        LabelTemplate::create($data);

        return redirect()->route('businesses.catalog.labels.index', $business)
            ->with('success', trans('catalog.label_template_created'));
    }

    public function update(int $business, int $template, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('printLabels', [Product::class, $business]);
        $template = $this->templateOf($business, $template);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'width_mm' => ['required', 'numeric', 'min:20', 'max:210'],
            'height_mm' => ['required', 'numeric', 'min:10', 'max:297'],
            'columns' => ['required', 'integer', 'min:1', 'max:10'],
            'show_name' => ['nullable', 'boolean'],
            'show_price' => ['nullable', 'boolean'],
            'show_sku' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        if (($validated['is_default'] ?? false) === true) {
            LabelTemplate::query()
                ->where('business_id', $business->getKey())
                ->where('id', '!=', $template->getKey())
                ->update(['is_default' => false]);
        }

        $template->update($validated);

        return redirect()->route('businesses.catalog.labels.index', $business)
            ->with('success', trans('catalog.label_template_updated'));
    }

    public function destroy(int $business, int $template): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('printLabels', [Product::class, $business]);
        $template = $this->templateOf($business, $template);

        if ($template->is_default) {
            throw ValidationException::withMessages([
                'template' => trans('catalog.label_template_default_cannot_delete'),
            ]);
        }

        $remaining = LabelTemplate::query()
            ->where('business_id', $business->getKey())
            ->where('id', '!=', $template->getKey())
            ->count();

        if ($remaining === 0) {
            throw ValidationException::withMessages([
                'template' => trans('catalog.label_template_last_cannot_delete'),
            ]);
        }

        $template->delete();

        return redirect()->route('businesses.catalog.labels.index', $business)
            ->with('success', trans('catalog.label_template_deleted'));
    }

    private function templateOf(Business $business, int $id): LabelTemplate
    {
        return LabelTemplate::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);
    }
}
