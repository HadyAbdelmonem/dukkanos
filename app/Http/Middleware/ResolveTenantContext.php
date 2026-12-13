<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Shared\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the tenant for the request (F2.5, ADR-002 decision 2).
 *
 * Runs AFTER `auth` and `two-factor` on the business route group.
 * The route's `{business}` parameter names the business; the
 * authenticated session's user plus an ACTIVE membership
 * authorises it. A foreign or nonexistent id 404s — nothing leaks
 * about whether it exists. Routes without a `{business}`
 * parameter leave the context empty.
 *
 * The request payload is never consulted: a `business_id` (or
 * branch / warehouse / cash-account id) submitted by the client
 * is untrusted input (E2.4).
 */
final class ResolveTenantContext
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $businessId = $request->route('business');

        if ($businessId === null) {
            return $next($request);
        }

        $businessId = (int) $businessId;

        // One tenant source (Phase 18, F18.3): under a shop
        // address the slug already resolved the tenant, and a
        // {business} parameter that disagrees is a 404 — checked
        // again here although ResolveShopSlug asserted it first,
        // so no route registration mistake can reopen the gap.
        $shop = $request->attributes->get('shop_business');

        if ($shop instanceof Business && (int) $shop->getKey() !== $businessId) {
            abort(404);
        }

        /** @var Business $business */
        $business = Business::query()
            ->whereHas('members', fn ($query) => $query
                ->where('user_id', $request->user()->getKey())
                ->where('status', BusinessMember::STATUS_ACTIVE))
            ->findOrFail($businessId);

        // A suspended shop refuses every business route with 403
        // (Phase 17, F17.5) — page and JSON alike. Resolution
        // above already 404ed a foreign id, so this refusal only
        // ever reaches a real member and leaks nothing. The
        // platform console is not a business route and is
        // unaffected, which is how the shop gets reactivated.
        if ($business->isSuspended()) {
            abort(403, trans('platform.shop_suspended_message'));
        }

        $this->context->set($business);

        // A restore in progress locks the tenant read-only (F12.11):
        // writes are refused with 423, reads still work so the owner
        // can watch the restore page.
        if ($business->restore_lock_at !== null && ! $request->isMethodSafe()) {
            abort(423, trans('backups.tenant_locked'));
        }

        try {
            return $next($request);
        } finally {
            // The context is strictly request-scoped: clear it once
            // the response is built, so it can never leak into a
            // later request sharing this application instance
            // (tests, and any long-lived worker such as Octane).
            $this->context->clear();
        }
    }
}
