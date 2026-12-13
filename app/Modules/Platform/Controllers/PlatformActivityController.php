<?php

declare(strict_types=1);

namespace App\Modules\Platform\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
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
 * Cross-business activity feed (Phase 17, F17.7). Read-only:
 * the console never edits or deletes an audit row. Change
 * values are not rendered (metadata only, P17-ADR-02).
 */
final class PlatformActivityController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('platform.viewActivity');

        /** @var User $actor */
        $actor = $request->user();

        AuditLogger::record('platform.console_viewed', $actor, [
            'page' => ['old' => null, 'new' => 'activity'],
        ], $actor, null);

        $businessId = $request->query('business_id');
        $userId = $request->query('user_id');
        $action = trim((string) $request->query('action', ''));
        $from = trim((string) $request->query('from', ''));
        $to = trim((string) $request->query('to', ''));

        $logs = AuditLog::query()
            ->withoutGlobalScope(TenantScope::class)
            ->when(is_numeric($businessId), fn ($query) => $query->where('business_id', (int) $businessId))
            ->when(is_numeric($userId), fn ($query) => $query->where('user_id', (int) $userId))
            ->when($action !== '', fn ($query) => $query->where('action', 'like', "%{$action}%"))
            ->when($from !== '', fn ($query) => $query->whereDate('created_at', '>=', $from))
            ->when($to !== '', fn ($query) => $query->whereDate('created_at', '<=', $to))
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return Inertia::render('Platform/Activity', [
            'activity' => [
                'data' => PlatformPresenter::activity($logs->items()),
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'total' => $logs->total(),
                'prev_page_url' => $logs->previousPageUrl(),
                'next_page_url' => $logs->nextPageUrl(),
            ],
            'filters' => [
                'business_id' => is_numeric($businessId) ? (int) $businessId : null,
                'user_id' => is_numeric($userId) ? (int) $userId : null,
                'action' => $action,
                'from' => $from,
                'to' => $to,
            ],
            'businesses' => Business::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Business $business): array => [
                    'id' => (int) $business->getKey(),
                    'name' => $business->name,
                ])->values()->all(),
            'users' => User::query()
                ->orderBy('name')
                ->get(['id', 'name', 'email'])
                ->map(fn (User $user): array => [
                    'id' => (int) $user->getKey(),
                    'name' => $user->name,
                    'email' => $user->email,
                ])->values()->all(),
        ]);
    }
}
