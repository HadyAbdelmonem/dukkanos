<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\User;
use App\Modules\Platform\Support\ShopAddress;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Http\Request;

/**
 * Where a signed-in user lands (Phase 18, F18.5).
 *
 * - The platform owner lands on the console — always. The
 *   console is his home; shop screens stay reachable from the
 *   chooser when he also holds a membership.
 * - A user with exactly one accessible business goes straight
 *   to that shop's dashboard under its address `/s/<slug>` — no
 *   chooser with a list of one (the defect the owner reported).
 * - Several accessible businesses keep the chooser, which lists
 *   each shop with its address.
 * - No accessible business: the chooser's empty state explains.
 *
 * "Accessible" = an ACTIVE membership in a shop that is not
 * suspended. An archived shop still counts (its history is
 * readable); a suspended one does not, because its routes 403.
 *
 * A deep intended URL (the page a guest was bounced from) always
 * wins over the landing rule; only the generic destinations
 * (`/`, the chooser) are replaced by it.
 */
final class PostLoginLanding
{
    public function pathFor(User $user): string
    {
        if ($user->isPlatformOwner()) {
            return '/platform';
        }

        $businesses = $this->accessibleBusinesses($user);

        if (count($businesses) === 1) {
            return ShopAddress::dashboardPath($businesses[0]);
        }

        return '/businesses';
    }

    /**
     * The redirect target after sign-in / two-factor: the
     * session's intended URL when it names a real page, the
     * landing rule otherwise. Consumes the intended URL.
     */
    public function intendedPath(Request $request, User $user, ?string $fallback = null): string
    {
        $intended = $request->session()->pull('url.intended');

        if (is_string($intended) && $intended !== '') {
            $path = parse_url($intended, PHP_URL_PATH);

            if (is_string($path) && ! in_array($path, ['/', '/businesses'], true)) {
                return $intended;
            }
        }

        return $fallback ?? $this->pathFor($user);
    }

    /** @return array<int, Business> */
    private function accessibleBusinesses(User $user): array
    {
        return Business::query()
            ->where('status', '!=', Business::STATUS_SUSPENDED)
            ->whereHas('members', fn ($query) => $query
                ->withoutGlobalScope(TenantScope::class)
                ->where('user_id', $user->getKey())
                ->where('status', BusinessMember::STATUS_ACTIVE))
            ->orderBy('id')
            ->limit(2)
            ->get()
            ->all();
    }
}
