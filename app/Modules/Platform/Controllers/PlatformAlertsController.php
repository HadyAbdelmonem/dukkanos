<?php

declare(strict_types=1);

namespace App\Modules\Platform\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Support\PlanAlerts;
use App\Shared\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Alerts in the platform console (18 Dec 2026): every shop with its
 * plan, period start and end, days left and status, nearest end first.
 * Trials are in the same list with their trial end, so one screen
 * answers "who runs out next" for both kinds of access.
 */
final class PlatformAlertsController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('platform.viewShops');

        AuditLogger::record('platform.console_viewed', $request->user(), [
            'page' => ['old' => null, 'new' => 'alerts'],
        ], $request->user(), null);

        return Inertia::render('Platform/Alerts/Index', [
            'rows' => PlanAlerts::rows(),
        ]);
    }
}
