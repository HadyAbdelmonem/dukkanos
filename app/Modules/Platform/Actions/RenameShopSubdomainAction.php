<?php

declare(strict_types=1);

namespace App\Modules\Platform\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Platform\Models\BusinessSlugRedirect;
use App\Modules\Platform\Support\Subdomain;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Rename a shop's address slug (Phase 18, F18.7).
 *
 * Platform-owner only (the controller authorises
 * `platform.renameShop`); a shop user has no endpoint, form field
 * or request rule that can touch `subdomain` — it is immutable
 * from the shop side. The old slug keeps redirecting to the new
 * address for 30 days (`business_slug_redirects`), and the
 * business id never changes, so no document, balance or stored
 * link breaks. Renaming to the current slug is a no-op with a
 * message, not a duplicate audit row.
 *
 * @return array{business: Business, changed: bool, old_slug: string|null}
 */
final class RenameShopSubdomainAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var User $actor */
        /** @var Business $business */
        /** @var string $rawSlug */
        [$actor, $business, $rawSlug] = $args;

        $slug = Str::lower(trim($rawSlug));

        $business = Business::query()->lockForUpdate()->findOrFail($business->getKey());
        $oldSlug = $business->subdomain;

        if ($slug === $oldSlug) {
            return ['business' => $business, 'changed' => false, 'old_slug' => $oldSlug];
        }

        $reason = Subdomain::unavailableReason($slug, (int) $business->getKey());

        if ($reason !== null) {
            throw ValidationException::withMessages([
                'subdomain' => trans($reason),
            ]);
        }

        // Reclaiming one of this shop's own retired slugs: the
        // redirect row for it is spent the moment it is live again.
        BusinessSlugRedirect::query()
            ->where('old_slug', $slug)
            ->where('business_id', $business->getKey())
            ->delete();

        if ($oldSlug !== null && $oldSlug !== '') {
            BusinessSlugRedirect::query()->updateOrCreate(
                ['old_slug' => $oldSlug],
                [
                    'business_id' => $business->getKey(),
                    'expires_at' => now()->addDays((int) config('platform.slug_redirect_days', 30)),
                ],
            );
        }

        $business->forceFill(['subdomain' => $slug])->save();

        AuditLogger::record('platform.shop_subdomain_renamed', $business, [
            'target_business_id' => ['old' => null, 'new' => (int) $business->getKey()],
            'subdomain' => ['old' => $oldSlug, 'new' => $slug],
        ], $actor, null);

        return ['business' => $business, 'changed' => true, 'old_slug' => $oldSlug];
    }
}
