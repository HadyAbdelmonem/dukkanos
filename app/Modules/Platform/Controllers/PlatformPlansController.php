<?php

declare(strict_types=1);

namespace App\Modules\Platform\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Models\Plan;
use App\Modules\Platform\Requests\PlanRequest;
use App\Shared\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Plans in the platform console (18 Dec 2026).
 *
 * The catalogue is data, not code: the platform owner names a tier,
 * sets its branch and employee ceilings and its monthly price, and the
 * shop page assigns it. Nothing here charges, invoices or pays — the
 * money still arrives outside the app, exactly as subscriptions do.
 * Every write is audited with `business_id` null, like the rest of the
 * console.
 */
final class PlatformPlansController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('platform.viewShops');

        AuditLogger::record('platform.console_viewed', $request->user(), [
            'page' => ['old' => null, 'new' => 'plans'],
        ], $request->user(), null);

        $plans = Plan::query()
            ->withCount('businesses')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return Inertia::render('Platform/Plans/Index', [
            'plans' => $plans->map(fn (Plan $plan): array => [
                'id' => (int) $plan->getKey(),
                'name' => $plan->name,
                'max_branches' => $plan->max_branches,
                'max_employees' => $plan->max_employees,
                'monthly_price' => $plan->monthly_price,
                'is_active' => (bool) $plan->is_active,
                'sort_order' => (int) $plan->sort_order,
                'shops_count' => (int) $plan->businesses_count,
            ])->values()->all(),
        ]);
    }

    public function store(PlanRequest $request): RedirectResponse
    {
        Gate::authorize('platform.createShop');

        $data = $request->validated();

        $plan = Plan::create([
            'name' => $data['name'],
            'max_branches' => $data['max_branches'] ?? null,
            'max_employees' => $data['max_employees'] ?? null,
            'monthly_price' => $data['monthly_price'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort_order' => $data['sort_order'] ?? 0,
        ]);

        AuditLogger::record('platform.plan_created', $plan, [
            'name' => ['old' => null, 'new' => $plan->name],
            'max_branches' => ['old' => null, 'new' => (string) $plan->max_branches],
            'max_employees' => ['old' => null, 'new' => (string) $plan->max_employees],
            'monthly_price' => ['old' => null, 'new' => (string) $plan->monthly_price],
        ], $request->user());

        return back()->with('success', trans('plans.created'));
    }

    public function update(PlanRequest $request, int $plan): RedirectResponse
    {
        Gate::authorize('platform.createShop');

        $target = Plan::query()->findOrFail($plan);
        $data = $request->validated();

        $old = [
            'name' => $target->name,
            'max_branches' => $target->max_branches,
            'max_employees' => $target->max_employees,
            'monthly_price' => $target->monthly_price,
            'is_active' => (bool) $target->is_active,
        ];

        $target->forceFill([
            'name' => $data['name'],
            'max_branches' => $data['max_branches'] ?? null,
            'max_employees' => $data['max_employees'] ?? null,
            'monthly_price' => $data['monthly_price'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? $old['is_active']),
            'sort_order' => $data['sort_order'] ?? $target->sort_order,
        ])->save();

        AuditLogger::record('platform.plan_updated', $target, [
            'name' => ['old' => $old['name'], 'new' => $target->name],
            'max_branches' => ['old' => (string) $old['max_branches'], 'new' => (string) $target->max_branches],
            'max_employees' => ['old' => (string) $old['max_employees'], 'new' => (string) $target->max_employees],
            'monthly_price' => ['old' => (string) $old['monthly_price'], 'new' => (string) $target->monthly_price],
            'is_active' => ['old' => $old['is_active'] ? 'yes' : 'no', 'new' => $target->is_active ? 'yes' : 'no'],
        ], $request->user());

        return back()->with('success', trans('plans.saved'));
    }
}
