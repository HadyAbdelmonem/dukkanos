<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Support\SubscriptionState;
use App\Modules\Business\Support\TrialState;
use App\Shared\Dates\BusinessTime;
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

        // An expired free trial is read-only (18 Dec 2026): writes are
        // refused with 423 and a clear Arabic message, reads keep
        // working so the owner still sees their own data and the
        // banner. Activating the plan in the console clears it. This
        // is deliberately the gentler of the two options: nothing is
        // deleted and nothing is locked away.
        $trial = TrialState::for($business);

        if ($trial->readOnly && ! $request->isMethodSafe()) {
            // A paid subscription that ran out says so in its own
            // words (18 Dec 2026); an expired trial keeps its message.
            $message = SubscriptionState::for($business)->isReadOnly()
                ? trans('subscriptions.subscription_expired_readonly')
                : trans('subscriptions.trial_expired_readonly');

            // A page write goes back to the form with the Arabic reason
            // in the app's own toast; an API/JSON caller gets a 423 so
            // it can tell a refusal from a success.
            if (! $request->expectsJson()) {
                return back()->with('error', $message);
            }

            abort(423, $message);
        }

        $this->context->set($business);

        // One clock for every screen (18 Dec 2026): lists, document
        // pages, print sheets and receipts all format through this.
        BusinessTime::use($business->timezone);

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
