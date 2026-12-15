<?php

declare(strict_types=1);

namespace App\Modules\Platform\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform console shell (Phase 17, F17.2). Its own layout, no
 * business context bound, header counts only — metadata, never
 * shop financial data (P17-ADR-02). The view itself is audited
 * (F17.8: every console read and write leaves a row).
 */
final class PlatformDashboardController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('platform');

        /** @var User $actor */
        $actor = $request->user();

        AuditLogger::record('platform.console_viewed', $actor, [
            'page' => ['old' => null, 'new' => 'dashboard'],
        ], $actor, null);

        $shopsByStatus = Business::query()
            ->groupBy('status')
            ->selectRaw('status, COUNT(*) as total')
            ->pluck('total', 'status')
            ->map(fn ($total): int => (int) $total)
            ->all();

        $sessionLifetime = (int) config('session.lifetime', 120);

        return Inertia::render('Platform/Index', [
            'counts' => [
                'shops_total' => array_sum($shopsByStatus),
                'shops_active' => $shopsByStatus[Business::STATUS_ACTIVE] ?? 0,
                'shops_suspended' => $shopsByStatus[Business::STATUS_SUSPENDED] ?? 0,
                'shops_archived' => $shopsByStatus[Business::STATUS_ARCHIVED] ?? 0,
                'users' => User::query()->count(),
                'memberships' => BusinessMember::query()
                    ->withoutGlobalScope(TenantScope::class)
                    ->where('status', BusinessMember::STATUS_ACTIVE)
                    ->count(),
                'active_sessions' => DB::table('sessions')
                    ->whereNotNull('user_id')
                    ->where('last_activity', '>=', now()->subMinutes($sessionLifetime)->timestamp)
                    ->count(),
                'actions_24h' => AuditLog::query()
                    ->withoutGlobalScope(TenantScope::class)
                    ->where('created_at', '>=', now()->subDay())
                    ->count(),
            ],
        ]);
    }
}
