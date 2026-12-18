<?php

declare(strict_types=1);

namespace App\Modules\Platform\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\TrialState;
use App\Modules\Platform\Actions\ActivateShopAction;
use App\Modules\Platform\Actions\SuspendShopAction;
use App\Modules\Platform\Support\ShopAddress;
use App\Shared\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Subscriptions in the platform console (18 Dec 2026).
 *
 * Two lists, one page: المشتركون (a plan was activated) and التجربة
 * المجانية (no plan yet). Metadata only, like the shops page — no
 * financial documents, no customer data. Every write is audited with
 * `business_id` null and the target shop in the payload, exactly as
 * the rest of the console does it.
 *
 * Activating records the date and the owner who did it, which is the
 * whole point: the money arrives by InstaPay, outside the app, and
 * this row is the receipt.
 */
final class PlatformSubscriptionsController extends Controller
{
    public function subscribers(Request $request): Response
    {
        return $this->listing($request, true);
    }

    public function trials(Request $request): Response
    {
        return $this->listing($request, false);
    }

    public function activate(Request $request, int $business): RedirectResponse
    {
        $shop = Business::query()->findOrFail($business);
        // The policy method takes the shop: Gate needs it as the second
        // argument, or the call fails before the action runs.
        Gate::authorize('platform.activateShop', $shop);
        $actor = $request->user();
        $wasSuspended = $shop->isSuspended();

        $shop->forceFill([
            'plan_activated_at' => now(),
            'plan_activated_by' => $actor?->getKey(),
            'trial_warned_three_days_at' => null,
            'trial_warned_last_day_at' => null,
            'status' => Business::STATUS_ACTIVE,
            'suspended_at' => null,
            'suspended_reason' => null,
        ])->save();

        AuditLogger::record('platform.plan_activated', $shop, [
            'plan_activated_at' => ['old' => null, 'new' => (string) $shop->plan_activated_at],
            'activated_by' => ['old' => null, 'new' => (string) $actor?->email],
            'was_suspended' => ['old' => null, 'new' => $wasSuspended ? 'yes' : 'no'],
        ], $actor);

        return back()->with('success', trans('subscriptions.activated'));
    }

    public function suspend(Request $request, int $business, SuspendShopAction $suspend): RedirectResponse
    {
        $shop = Business::query()->findOrFail($business);
        Gate::authorize('platform.suspendShop', $shop);
        $suspend($request->user(), $shop, (string) $request->input('reason', trans('subscriptions.suspended')));

        return back()->with('success', trans('subscriptions.suspended'));
    }

    public function reactivate(Request $request, int $business, ActivateShopAction $activate): RedirectResponse
    {
        $shop = Business::query()->findOrFail($business);
        Gate::authorize('platform.activateShop', $shop);
        $activate($request->user(), $shop);

        return back()->with('success', trans('subscriptions.reactivated'));
    }

    public function note(Request $request, int $business): RedirectResponse
    {
        $shopForGate = Business::query()->findOrFail($business);
        Gate::authorize('platform.activateShop', $shopForGate);

        $validated = $request->validate([
            'plan_note' => ['nullable', 'string', 'max:255'],
        ]);

        $shop = Business::query()->findOrFail($business);
        $old = $shop->plan_note;

        $shop->forceFill(['plan_note' => $validated['plan_note'] ?? null])->save();

        AuditLogger::record('platform.plan_note', $shop, [
            'plan_note' => ['old' => $old, 'new' => $shop->plan_note],
        ], $request->user());

        return back()->with('success', trans('subscriptions.note_saved'));
    }

    private function listing(Request $request, bool $paid): Response
    {
        Gate::authorize('platform.viewShops');

        $search = trim((string) $request->query('q', ''));

        $shops = Business::query()
            ->with(['owner'])
            ->when($paid,
                fn ($query) => $query->whereNotNull('plan_activated_at'),
                fn ($query) => $query->whereNull('plan_activated_at'),
            )
            ->when($search !== '', fn ($query) => $query->where(
                fn ($inner) => $inner
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('subdomain', 'like', "%{$search}%")
                    ->orWhereHas('owner', fn ($owner) => $owner
                        ->where('email', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")),
            ))
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        AuditLogger::record(
            $paid ? 'platform.subscribers_viewed' : 'platform.trials_viewed',
            null,
            [],
            $request->user(),
        );

        return Inertia::render('Platform/Subscriptions/Index', [
            'mode' => $paid ? 'subscribers' : 'trials',
            'rows' => [
                'data' => array_map(fn (Business $shop): array => $this->row($shop), $shops->items()),
                'current_page' => $shops->currentPage(),
                'last_page' => $shops->lastPage(),
                'total' => $shops->total(),
                'prev_page_url' => $shops->previousPageUrl(),
                'next_page_url' => $shops->nextPageUrl(),
            ],
            'filters' => ['q' => $search],
        ]);
    }

    /** @return array<string, mixed> */
    private function row(Business $shop): array
    {
        $trial = TrialState::for($shop);
        $owner = $shop->owner;

        return [
            'id' => $shop->getKey(),
            'name' => $shop->name,
            'address' => ShopAddress::pathFor($shop),
            'owner_name' => $owner?->name,
            'owner_email' => $owner?->email,
            'signed_up_at' => $owner?->created_at?->toDateString() ?? $shop->created_at?->toDateString(),
            'trial_ends_at' => $shop->trial_ends_at?->toDateString(),
            'plan_status' => $shop->isSuspended() ? 'suspended' : $trial->state,
            'days_left' => $trial->daysLeft,
            'plan_activated_at' => $shop->plan_activated_at?->toDateString(),
            'plan_note' => $shop->plan_note,
            'suspended' => $shop->isSuspended(),
        ];
    }
}
