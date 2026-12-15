<?php

declare(strict_types=1);

namespace App\Modules\Platform\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Platform\Support\PlatformPresenter;
use App\Shared\Audit\AuditLogger;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform users list (Phase 17, F17.6). Paginated and
 * searchable; whitelisted metadata only — no password hash,
 * two-factor secret, recovery code or token is ever rendered.
 */
final class PlatformUsersController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('platform.viewUsers');

        /** @var User $actor */
        $actor = $request->user();

        AuditLogger::record('platform.console_viewed', $actor, [
            'page' => ['old' => null, 'new' => 'users'],
        ], $actor, null);

        $search = trim((string) $request->query('q', ''));
        $businessId = $request->query('business_id');
        $role = trim((string) $request->query('role', ''));

        $users = User::query()
            ->when($search !== '', fn ($query) => $query->where(
                fn ($inner) => $inner
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%"),
            ))
            ->when(is_numeric($businessId), fn ($query) => $query->whereHas(
                'businessMembers',
                fn ($members) => $members
                    ->withoutGlobalScope(TenantScope::class)
                    ->where('business_id', (int) $businessId),
            ))
            ->when($role !== '', fn ($query) => $query->whereHas(
                'businessMembers.memberRoles.role',
                fn ($roles) => $roles
                    ->withoutGlobalScope(TenantScope::class)
                    ->where('template', $role),
            ))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Platform/Users', [
            'users' => [
                'data' => PlatformPresenter::users($users->items()),
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'total' => $users->total(),
                'prev_page_url' => $users->previousPageUrl(),
                'next_page_url' => $users->nextPageUrl(),
            ],
            'filters' => [
                'q' => $search,
                'business_id' => is_numeric($businessId) ? (int) $businessId : null,
                'role' => $role,
            ],
            'businesses' => Business::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Business $business): array => [
                    'id' => (int) $business->getKey(),
                    'name' => $business->name,
                ])->values()->all(),
        ]);
    }
}
