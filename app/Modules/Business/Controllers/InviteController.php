<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Actions\AcceptInviteAction;
use App\Modules\Business\Actions\DeclineInviteAction;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * My invites (F2.4). A user sees only their own pending invites —
 * the member row is resolved by (id, acting user), so another
 * user's invite 404s.
 */
final class InviteController extends Controller
{
    public function index(): Response
    {
        $members = BusinessMember::query()
            ->where('user_id', $this->user()->getKey())
            ->where('status', BusinessMember::STATUS_INVITED)
            ->with(['business', 'memberRoles.role'])
            ->orderByDesc('invited_at')
            ->get()
            ->map(fn (BusinessMember $member) => [
                'id' => $member->id,
                'business' => [
                    'id' => $member->business->id,
                    'name' => $member->business->name,
                ],
                'roles' => $member->memberRoles->map(fn ($assignment) => [
                    'role_name' => $assignment->role->name,
                    'template' => $assignment->role->template,
                    'branch_id' => $assignment->branch_id,
                ])->values(),
                'invited_at' => $member->invited_at?->toDateTimeString(),
            ])->values();

        return Inertia::render('Invites/Index', [
            'invites' => $members,
        ]);
    }

    public function accept(int $member, AcceptInviteAction $action): RedirectResponse
    {
        $member = $this->myInvite($member);

        $action($member, $this->user());

        return redirect()->route('businesses.show', $member->business_id)
            ->with('success', trans('members.invite_accepted'));
    }

    public function decline(int $member, DeclineInviteAction $action): RedirectResponse
    {
        $member = $this->myInvite($member);

        $action($member, $this->user());

        return back()->with('success', trans('members.invite_declined'));
    }

    private function myInvite(int $id): BusinessMember
    {
        /** @var BusinessMember $member */
        $member = BusinessMember::query()
            ->where('user_id', $this->user()->getKey())
            ->findOrFail($id);

        return $member;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
