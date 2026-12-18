<?php

namespace App\Http\Middleware;

use App\Modules\Business\Models\Alert;
use App\Modules\Business\Models\AlertRecipient;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Support\SubscriptionState;
use App\Modules\Business\Support\TrialState;
use App\Shared\Dates\BusinessTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $locale = app()->getLocale();

        return [
            ...parent::share($request),
            // Locale + text direction for the frontend shell (F1.4).
            'locale' => $locale,
            'dir' => $locale === 'ar' ? 'rtl' : 'ltr',
            // Authenticated user (F2.1): id, name and email only — never
            // sensitive data — so the layout can show auth state.
            // Phase 17 adds the platform flag so shop-side screens
            // can hide creation/console entries from shop users
            // (the endpoints enforce it regardless).
            'auth' => [
                'user' => $request->user()
                    ? [
                        ...$request->user()->only(['id', 'name', 'email']),
                        'is_platform_owner' => $request->user()->isPlatformOwner(),
                    ]
                    : null,
            ],
            // Free trial (18 Dec 2026): the banner in the app shell
            // reads this and nothing else, so it can never disagree
            // with the read-only gate on the server.
            'trial' => fn () => TrialState::for($this->currentBusiness($request))->toArray(),
            // Subscription period (18 Dec 2026): the banner reads this,
            // and the read-only gate enforces the same end date.
            'subscription' => fn () => SubscriptionState::for($this->currentBusiness($request))->toArray(),
            // The default branch a form opens on (18 Dec 2026): the
            // shop's first branch, so no create screen starts on «—».
            'defaultBranchId' => fn (): ?int => $this->defaultBranchId($request),
            // The shop's today (18 Dec 2026): forms open on the branch's
            // date, not UTC's, so a document never starts on yesterday.
            'today' => fn (): string => \Carbon\CarbonImmutable::now(BusinessTime::timezone())->toDateString(),
            // Flash messages (F2.1): the layout turns them into toasts.
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
            // Unread alert count for the current business (F10.5):
            // 0 when there is no business in the route, no user,
            // or the user cannot view alerts — the count never
            // leaks the existence of alerts they cannot see.
            // Lazily resolved so non-business pages pay nothing.
            'alertsUnreadCount' => fn () => $this->unreadAlertCount($request),
            // Platform alert badge (18 Dec 2026): shops whose
            // subscription or trial ends within three days or has
            // already ended. Zero for anyone who is not the platform
            // owner, so it never leaks shops to a shop user.
            'platformAlertsCount' => fn () => $this->platformAlertsCount($request),
            // Training mode (F12.7, E12.6): true when the page is
            // inside a sandbox business, so the shell can mark every
            // page clearly. False when there is no business in the
            // route — the flag never leaks a business's existence to
            // a non-member (the business is only loaded, never
            // listed, and the route itself 404s for outsiders).
            'sandboxBusiness' => fn () => $this->isSandboxBusiness($request),
            // Permission names the user holds in the current business
            // (2026-12-09): the sidebar hides links the role does not
            // allow. Names only, lazily resolved, empty outside a
            // business route or for non-members; backend policies
            // still enforce every request.
            'permissions' => fn () => $this->permissions($request),
            // The shop address the request came in under (Phase
            // 18), so the shell can show /s/<slug> and keep links
            // inside it. Null outside a shop address.
            'shopAddress' => fn () => $request->attributes->get('shop_slug') !== null
                ? '/s/'.$request->attributes->get('shop_slug')
                : null,
        ];
    }

    /**
     * Phase 18 (F18.3): shared props never describe a business
     * other than the one the shop address resolved.
     */
    private function shopMismatch(Request $request, mixed $businessId): bool
    {
        $shop = $request->attributes->get('shop_business');

        return $shop instanceof Business
            && is_numeric($businessId)
            && (int) $shop->getKey() !== (int) $businessId;
    }

    /** @return array<int, string> */
    private function permissions(Request $request): array
    {
        $user = $request->user();
        $businessId = $request->route('business');

        if ($user === null || ! is_numeric($businessId) || $this->shopMismatch($request, $businessId)) {
            return [];
        }

        $business = Business::query()->find((int) $businessId);

        if ($business === null) {
            return [];
        }

        // The sidebar's permission list changes only when a role or a
        // membership changes, but it was 3 queries on every authenticated
        // page (audit, 18 Dec 2026). Cached for 60 s per user+business.
        // Safe to cache: this list is for UI visibility only — every
        // backend check goes through PermissionService::userCan(), which is
        // NOT cached and still enforces scope on every request.
        return Cache::remember(
            'inertia:permissions:'.$user->getKey().':'.$business->getKey(),
            now()->addSeconds(60),
            fn (): array => app(PermissionService::class)->permissionsFor($user, $business),
        );
    }

    /** The business in the route, for the trial banner (18 Dec 2026). */
    private function currentBusiness(Request $request): ?Business
    {
        $businessId = $request->route('business');

        if (! is_numeric($businessId) || $this->shopMismatch($request, $businessId)) {
            return null;
        }

        return Business::query()->find((int) $businessId);
    }


    /** The branch a create form opens on: the shop's first branch. */
    private function defaultBranchId(Request $request): ?int
    {
        $business = $this->currentBusiness($request);

        if ($business === null) {
            return null;
        }

        $id = $business->branches()->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    private function isSandboxBusiness(Request $request): bool
    {
        $businessId = $request->route('business');

        if (! is_numeric($businessId) || $this->shopMismatch($request, $businessId)) {
            return false;
        }

        $business = Business::query()->find((int) $businessId);

        return $business !== null && (bool) $business->is_sandbox;
    }

    private function platformAlertsCount(Request $request): int
    {
        $user = $request->user();

        if (! $user instanceof \App\Modules\Identity\Models\User || ! $user->isPlatformOwner()) {
            return 0;
        }

        return \App\Modules\Platform\Support\PlanAlerts::count();
    }

    private function unreadAlertCount(Request $request): int
    {
        $user = $request->user();

        if ($user === null) {
            return 0;
        }

        $businessId = $request->route('business');

        if (! is_numeric($businessId) || $this->shopMismatch($request, $businessId)) {
            return 0;
        }

        $business = Business::query()->find((int) $businessId);

        if ($business === null) {
            return 0;
        }

        if (! app(PermissionService::class)->userCan($user, $business, 'alerts.view')) {
            return 0;
        }

        // A badge count: the same whereHas count ran on every authenticated
        // page (audit, 18 Dec 2026). 60 s is the whole freshness a badge
        // needs; the alerts screen itself reads live rows.
        return (int) Cache::remember(
            'inertia:unread_alerts:'.$user->getKey().':'.$business->getKey(),
            now()->addSeconds(60),
            fn (): int => AlertRecipient::query()
                ->whereHas('alert', fn ($query) => $query
                    ->where('business_id', $business->getKey())
                    ->where('status', Alert::STATUS_OPEN)
                    ->notUnsubscribed((int) $business->getKey(), (int) $user->getKey()))
                ->where('user_id', $user->getKey())
                ->whereNull('read_at')
                ->count(),
        );
    }
}
