<?php

declare(strict_types=1);

namespace App\Modules\Identity\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\RevokeOtherSessionsAction;
use App\Modules\Identity\Actions\RevokeSessionAction;
use App\Modules\Identity\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Session management (F2.1): list the user's sessions from the
 * `sessions` table and revoke any session except the current one.
 */
final class SessionController extends Controller
{
    public function index(): Response
    {
        $user = $this->user();
        $currentId = session()->getId();

        $sessions = DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'ip_address' => $row->ip_address,
                'user_agent' => $row->user_agent,
                'last_activity' => Carbon::createFromTimestamp($row->last_activity)
                    ->setTimezone(config('app.timezone'))
                    ->toDateTimeString(),
                'is_current' => $row->id === $currentId,
            ])
            ->values()
            ->all();

        return Inertia::render('Sessions/Index', [
            'sessions' => $sessions,
        ]);
    }

    public function revoke(string $session, RevokeSessionAction $action): RedirectResponse
    {
        $action($this->user(), $session, session()->getId());

        return back()->with('success', trans('auth.session_revoked'));
    }

    public function revokeOthers(RevokeOtherSessionsAction $action): RedirectResponse
    {
        $action($this->user(), session()->getId());

        return back()->with('success', trans('auth.other_sessions_revoked'));
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
