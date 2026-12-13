<?php

declare(strict_types=1);

namespace App\Modules\Platform\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Platform\Support\ShopAddress;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The shop address itself — `GET /s/<slug>` (Phase 18, F18.2).
 *
 * ResolveShopSlug already resolved the tenant (unknown slug
 * 404s before this runs). A guest goes to this shop's sign-in; a
 * member goes to the dashboard under the address; a signed-in
 * non-member — platform owner included — gets the same neutral
 * 404 as a foreign business id. The slug grants nothing.
 */
final class ShopAddressController extends Controller
{
    public function home(Request $request): RedirectResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('shop_business');

        $user = $request->user();

        if ($user === null) {
            return redirect()->to(ShopAddress::loginPath($business));
        }

        $isMember = BusinessMember::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('business_id', $business->getKey())
            ->where('user_id', $user->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->exists();

        if (! $isMember) {
            abort(404);
        }

        // A suspended shop's dashboard route answers 403 with the
        // suspension message (ResolveTenantContext, F17.5).
        return redirect()->to(ShopAddress::dashboardPath($business));
    }
}
