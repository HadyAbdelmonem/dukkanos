<?php

declare(strict_types=1);

namespace App\Modules\Platform\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\SeatUsage;
use App\Modules\Identity\Models\User;
use App\Modules\Platform\Actions\ActivateShopAction;
use App\Modules\Platform\Actions\ProvisionShopAction;
use App\Modules\Platform\Actions\RenameShopSubdomainAction;
use App\Modules\Platform\Actions\SuspendShopAction;
use App\Modules\Platform\Models\BusinessSlugRedirect;
use App\Modules\Platform\Models\Plan;
use App\Modules\Platform\Requests\ProvisionShopRequest;
use App\Modules\Platform\Requests\RenameShopSubdomainRequest;
use App\Modules\Platform\Requests\SuspendShopRequest;
use App\Modules\Platform\Support\PlatformConflictException;
use App\Modules\Platform\Support\PlatformPresenter;
use App\Modules\Platform\Support\Subdomain;
use App\Shared\Audit\AuditLogger;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shops in the platform console (Phase 17, F17.3–F17.5).
 *
 * Metadata only (P17-ADR-02): no financial documents, balances
 * or customer data. Every read and write here is audited with
 * `business_id` null and the target business in the payload
 * (F17.8) — including failed attempts.
 */
final class PlatformShopsController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('platform.viewShops');

        $actor = $this->actor($request);
        $this->auditView($actor, 'shops');

        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        $shops = Business::query()
            ->when($search !== '', fn ($query) => $query->where(
                fn ($inner) => $inner
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('subdomain', 'like', "%{$search}%")
                    ->orWhereHas('owner', fn ($owner) => $owner
                        ->where('email', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")),
            ))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Platform/Shops/Index', [
            'shops' => [
                'data' => PlatformPresenter::shops($shops->items()),
                'current_page' => $shops->currentPage(),
                'last_page' => $shops->lastPage(),
                'total' => $shops->total(),
                'prev_page_url' => $shops->previousPageUrl(),
                'next_page_url' => $shops->nextPageUrl(),
            ],
            'filters' => ['q' => $search, 'status' => $status],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('platform.createShop');

        $this->auditView($this->actor($request), 'shops.create');

        return Inertia::render('Platform/Shops/Create', [
            'activityPresets' => Business::ACTIVITY_PRESETS,
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function store(ProvisionShopRequest $request, ProvisionShopAction $action): RedirectResponse
    {
        Gate::authorize('platform.createShop');

        $actor = $this->actor($request);

        try {
            $result = $this->provision($action, $actor, $request->validated());
        } catch (PlatformConflictException $e) {
            $this->auditFailure($actor, 'platform.shop_create_failed', $e->getMessage());
            abort(409, $e->getMessage());
        } catch (ValidationException $e) {
            $this->auditFailure($actor, 'platform.shop_create_failed', $e->getMessage());
            throw $e;
        }

        $business = $result['business'];

        if ($result['replayed']) {
            return redirect()->route('platform.shops.show', $business)
                ->with('warning', trans('platform.shop_already_created'));
        }

        // Shown once on the result screen, then gone: pulled from
        // the session by the detail page, never stored anywhere.
        session()->flash('provisioned_credentials', [
            'shop_name' => $business->name,
            'subdomain' => $business->subdomain,
            'owner_name' => $result['owner']->name,
            'owner_email' => $result['owner']->email,
            'temporary_password' => $result['temporary_password'],
        ]);

        return redirect()->route('platform.shops.show', $business)
            ->with('success', trans('platform.shop_created'));
    }

    public function show(Request $request, int $business): Response
    {
        Gate::authorize('platform.viewShops');

        $actor = $this->actor($request);
        $shop = Business::query()->findOrFail($business);

        AuditLogger::record('platform.shop_viewed', $shop, [
            'target_business_id' => ['old' => null, 'new' => (int) $shop->getKey()],
        ], $actor, null);

        $activity = AuditLog::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where(fn ($query) => $query
                ->where('business_id', $shop->getKey())
                ->orWhere(fn ($inner) => $inner
                    ->whereNull('business_id')
                    ->where('auditable_type', Business::class)
                    ->where('auditable_id', $shop->getKey())))
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return Inertia::render('Platform/Shops/Show', [
            'shop' => PlatformPresenter::shop($shop),
            'members' => PlatformPresenter::members($shop),
            // Phase 19 (F19.8): real-state setup checklist +
            // pending invitations with honest mail state.
            'setupSteps' => PlatformPresenter::setupChecklist($shop),
            'pendingInvitations' => PlatformPresenter::pendingInvitations($shop),
            'activity' => PlatformPresenter::activity($activity),
            // Plan card (18 Dec 2026): the tier assigned to this shop,
            // how many employee seats it is using, and every tier the
            // owner can pick from.
            'plan' => $this->planCard($shop),
            'planOptions' => Plan::query()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (Plan $plan): array => [
                    'id' => (int) $plan->getKey(),
                    'name' => $plan->name,
                    'max_branches' => $plan->max_branches,
                    'max_employees' => $plan->max_employees,
                    'monthly_price' => $plan->monthly_price,
                    'is_active' => (bool) $plan->is_active,
                ])
                ->values()
                ->all(),
            'credentials' => session()->pull('provisioned_credentials'),
            'slugRedirects' => BusinessSlugRedirect::query()
                ->where('business_id', $shop->getKey())
                ->where('expires_at', '>', now())
                ->orderBy('expires_at')
                ->get()
                ->map(fn (BusinessSlugRedirect $redirect): array => [
                    'old_slug' => $redirect->old_slug,
                    'expires_at' => $redirect->expires_at->toIso8601String(),
                ])
                ->all(),
        ]);
    }

    public function suspend(
        SuspendShopRequest $request,
        int $business,
        SuspendShopAction $action,
    ): RedirectResponse {
        $shop = Business::query()->findOrFail($business);
        Gate::authorize('platform.suspendShop', $shop);

        $actor = $this->actor($request);

        try {
            $result = $action($actor, $shop, trim((string) $request->validated('reason')));
        } catch (ValidationException $e) {
            $this->auditFailure($actor, 'platform.shop_suspend_failed', $e->getMessage(), $shop);
            throw $e;
        }

        return redirect()->route('platform.shops.show', $shop)
            ->with(
                $result['changed'] ? 'success' : 'warning',
                trans($result['changed'] ? 'platform.shop_suspended' : 'platform.shop_already_suspended'),
            );
    }

    public function activate(Request $request, int $business, ActivateShopAction $action): RedirectResponse
    {
        $shop = Business::query()->findOrFail($business);
        Gate::authorize('platform.activateShop', $shop);

        $actor = $this->actor($request);

        try {
            $result = $action($actor, $shop);
        } catch (ValidationException $e) {
            $this->auditFailure($actor, 'platform.shop_activate_failed', $e->getMessage(), $shop);
            throw $e;
        }

        return redirect()->route('platform.shops.show', $shop)
            ->with(
                $result['changed'] ? 'success' : 'warning',
                trans($result['changed'] ? 'platform.shop_activated' : 'platform.shop_already_active'),
            );
    }

    /**
     * Live slug availability for the create/rename forms (F18.1):
     * the answer comes from the server, never only the client.
     * Read-only metadata; the unique index still arbitrates a
     * concurrent create.
     */
    public function subdomainAvailable(Request $request): JsonResponse
    {
        Gate::authorize('platform.createShop');

        $slug = Str::lower(trim((string) $request->query('subdomain', '')));
        $except = $request->query('except_business_id');
        $reason = $slug === ''
            ? 'platform.subdomain_invalid'
            : Subdomain::unavailableReason($slug, is_numeric($except) ? (int) $except : null);

        return response()->json([
            'subdomain' => $slug,
            'available' => $reason === null,
            'message' => $reason === null
                ? trans('platform.subdomain_available')
                : trans($reason),
        ]);
    }

    /**
     * Rename the shop address (Phase 18, F18.7): platform owner
     * only, audited, old slug redirects for 30 days.
     */
    public function renameSubdomain(
        RenameShopSubdomainRequest $request,
        int $business,
        RenameShopSubdomainAction $action,
    ): RedirectResponse {
        $shop = Business::query()->findOrFail($business);
        Gate::authorize('platform.renameShop', $shop);

        $actor = $this->actor($request);

        try {
            $result = $action($actor, $shop, (string) $request->validated('subdomain'));
        } catch (ValidationException $e) {
            $this->auditFailure($actor, 'platform.shop_subdomain_rename_failed', $e->getMessage(), $shop);
            throw $e;
        } catch (QueryException $e) {
            // A concurrent rename/create took the slug between the
            // availability check and the write: a validation
            // error, never a 500 (F18.1).
            if (str_contains($e->getMessage(), 'subdomain')) {
                $this->auditFailure($actor, 'platform.shop_subdomain_rename_failed', 'subdomain_taken', $shop);
                throw ValidationException::withMessages([
                    'subdomain' => trans('platform.subdomain_taken'),
                ]);
            }

            throw $e;
        }

        return redirect()->route('platform.shops.show', $shop)
            ->with(
                $result['changed'] ? 'success' : 'warning',
                trans($result['changed'] ? 'platform.shop_subdomain_renamed' : 'platform.shop_subdomain_unchanged'),
            );
    }

    /**
     * Provision, retrying once on a unique-index race: two
     * concurrent submits with the same idempotency key — the
     * loser hits the ledger's unique index, rolls back, and the
     * retry finds the winner's row and replays it. A unique
     * violation that is NOT the idempotency ledger (subdomain /
     * owner email raced) becomes a validation error, not a 500.
     *
     * @param  array<string, mixed>  $data
     * @return array{business: Business, owner: User, temporary_password: string|null, replayed: bool}
     */
    private function provision(ProvisionShopAction $action, User $actor, array $data): array
    {
        try {
            return $action($actor, $data);
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'platform_provisioning_requests')) {
                return $action($actor, $data);
            }

            if (str_contains($e->getMessage(), 'subdomain')) {
                throw ValidationException::withMessages([
                    'subdomain' => trans('platform.subdomain_taken'),
                ]);
            }

            if (str_contains($e->getMessage(), 'provisioned_owner_id')
                || str_contains($e->getMessage(), 'users.email')
                || str_contains($e->getMessage(), 'users_email_unique')) {
                throw ValidationException::withMessages([
                    'owner_email' => trans('platform.owner_email_exists'),
                ]);
            }

            throw $e;
        }
    }

    /**
     * Assign a plan to a shop (18 Dec 2026). Lowering the plan never
     * removes or blocks an existing member: the limit is only read
     * before a new invitation.
     */
    public function setPlan(Request $request, int $business): RedirectResponse
    {
        $shop = Business::query()->findOrFail($business);
        Gate::authorize('platform.activateShop', $shop);

        $validated = $request->validate([
            'plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')],
        ]);

        $oldPlanId = $shop->plan_id;
        $newPlanId = $validated['plan_id'] ?? null;

        $shop->forceFill(['plan_id' => $newPlanId])->save();

        AuditLogger::record('platform.shop_plan_changed', $shop, [
            'plan_id' => ['old' => (string) $oldPlanId, 'new' => (string) $newPlanId],
        ], $request->user());

        return back()->with(
            'success',
            $newPlanId === null ? trans('plans.shop_plan_cleared') : trans('plans.shop_plan_saved'),
        );
    }

    /** @return array<string, mixed> */
    private function planCard(Business $shop): array
    {
        $plan = $shop->plan;

        return [
            'plan_id' => $plan?->getKey(),
            'name' => $plan?->name,
            'max_branches' => $plan?->max_branches,
            'max_employees' => $plan?->max_employees,
            'monthly_price' => $plan?->monthly_price,
            'employees_used' => SeatUsage::employeesInUse($shop),
            'branches_used' => $shop->branches()->count(),
        ];
    }

    private function actor(Request $request): User
    {
        /** @var User $actor */
        $actor = $request->user();

        return $actor;
    }

    private function auditView(User $actor, string $page): void
    {
        AuditLogger::record('platform.console_viewed', $actor, [
            'page' => ['old' => null, 'new' => $page],
        ], $actor, null);
    }

    private function auditFailure(User $actor, string $action, string $reason, ?Business $shop = null): void
    {
        AuditLogger::record($action, $shop ?? $actor, [
            'target_business_id' => ['old' => null, 'new' => $shop !== null ? (int) $shop->getKey() : null],
            'reason' => ['old' => null, 'new' => $reason],
        ], $actor, null);
    }
}
