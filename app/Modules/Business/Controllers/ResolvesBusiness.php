<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\User;

/**
 * Shared business resolution (F2.4). A business is resolvable only
 * when the acting user holds an ACTIVE membership in it; a foreign
 * or nonexistent id 404s — nothing leaks about whether it exists.
 * The policy then decides 403 vs allowed (a member without the
 * permission gets 403, which is fine: they already know the
 * business exists).
 */
trait ResolvesBusiness
{
    private function accessibleBusiness(int $id): Business
    {
        // Phase 18 (F18.3): under a shop address, only the shop
        // the slug resolved is resolvable here.
        $shop = request()->attributes->get('shop_business');

        if ($shop instanceof Business && (int) $shop->getKey() !== $id) {
            abort(404);
        }

        /** @var Business $business */
        $business = Business::query()
            ->whereHas('members', fn ($query) => $query
                ->where('user_id', $this->user()->getKey())
                ->where('status', BusinessMember::STATUS_ACTIVE))
            ->findOrFail($id);

        return $business;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
