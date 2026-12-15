<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Actions\AcceptInvitationAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Requests\AcceptInvitationRequest;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\LoginHistoryRecorder;
use App\Modules\Identity\Services\TwoFactorService;
use App\Modules\Platform\Support\ShopAddress;
use App\Shared\Audit\AuditLogger;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Invitation acceptance (Phase 19, F19.3/F19.7).
 *
 * `/invitations/{token}` (also under the shop address
 * `/s/<slug>/invitations/{token}`, which is what the email
 * links to) shows the shop, the invited email (read-only) and
 * the role, then either set-password (new account) or, for an
 * existing account, sign-in + confirm. Invalid, expired,
 * revoked, replaced and already-accepted links each show their
 * own honest message — never a silent redirect to login, and an
 * invalid token leaks no shop or email.
 */
final class InvitationController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $invitation = $this->byToken($token);
        $shop = $request->attributes->get('shop_business');

        if ($invitation !== null && $shop instanceof Business
            && (int) $shop->getKey() !== (int) $invitation->business_id) {
            $invitation = null;
        }

        if ($invitation === null) {
            return Inertia::render('Invitations/Accept', [
                'state' => 'invalid',
                'shop' => null,
                'email' => null,
                'name' => null,
                'roleLabel' => null,
                'expiresAt' => null,
                'existingAccount' => false,
                'signedInEmail' => $this->actor()?->email,
                'acceptPath' => $request->path(),
                'loginPath' => '/login',
            ]);
        }

        $business = $invitation->business;
        $existingAccount = User::query()->where('email', $invitation->email)->exists();
        $actor = $this->actor();

        // Existing account + guest: remember where to return
        // after sign-in (root sign-in, not the shop address —
        // F18.4 refuses non-members at the shop sign-in, and the
        // invitee is not a member until they confirm here).
        if ($existingAccount && $actor === null && $invitation->isPending()) {
            session()->put('url.intended', url('/'.$request->path()));
        }

        return Inertia::render('Invitations/Accept', [
            'state' => $business !== null && $business->isSuspended()
                ? 'suspended'
                : $invitation->state(),
            'shop' => $business !== null ? [
                'name' => $business->name,
                'address' => ShopAddress::pathFor($business),
            ] : null,
            'email' => $invitation->email,
            'name' => $invitation->name,
            'roleLabel' => $this->roleLabel($invitation),
            'expiresAt' => $invitation->expires_at->toIso8601String(),
            'existingAccount' => $existingAccount,
            'signedInEmail' => $actor?->email,
            'acceptPath' => '/'.$request->path(),
            'loginPath' => '/login',
        ]);
    }

    public function accept(
        AcceptInvitationRequest $request,
        string $token,
        AcceptInvitationAction $action,
        TwoFactorService $twoFactor,
    ): RedirectResponse {
        $shop = $request->attributes->get('shop_business');

        $result = $action([
            'token' => $token,
            'email' => $request->validated('email'),
            'name' => $request->validated('name'),
            'password' => $request->validated('password'),
            'actor' => $this->actor(),
            'expected_business_id' => $shop instanceof Business ? (int) $shop->getKey() : null,
        ]);

        return $this->landAfterAccept($result, $twoFactor);
    }

    /**
     * Confirm from "my invitations" while signed in as the
     * invited email (existing-account path, preserved). The
     * invitation id alone grants nothing: the action re-checks
     * the signed-in email against the invitation.
     */
    public function confirm(
        Request $request,
        int $invitation,
        AcceptInvitationAction $action,
        TwoFactorService $twoFactor,
    ): RedirectResponse {
        $result = $action([
            'invitation_id' => $invitation,
            'email' => $this->actor()?->email,
            'actor' => $this->actor(),
        ]);

        return $this->landAfterAccept($result, $twoFactor);
    }

    /** Decline a token invitation while signed in as its email. */
    public function decline(int $invitation): RedirectResponse
    {
        $actor = $this->actor();

        /** @var BusinessInvitation|null $row */
        $row = BusinessInvitation::query()
            ->withoutGlobalScope(TenantScope::class)
            ->whereKey($invitation)
            ->first();

        if ($row === null || $actor === null
            || Str::lower($actor->email) !== $row->email) {
            abort(404);
        }

        if ($row->isPending()) {
            $row->update(['revoked_at' => now()]);

            AuditLogger::record('members.invitation_declined', $row, [
                'email' => ['old' => null, 'new' => $row->email],
            ], $actor, $row->business_id);
        }

        return back()->with('success', trans('members.invite_declined'));
    }

    /**
     * Sign the accepted user in (new account) or keep the
     * existing session, then land on the shop dashboard —
     * through 2FA enrollment/challenge first when the existing
     * owner-enforcement rules require it (F19.7).
     *
     * @param  array{user: User, invitation: BusinessInvitation}  $result
     */
    private function landAfterAccept(array $result, TwoFactorService $twoFactor): RedirectResponse
    {
        $user = $result['user'];
        $business = $result['invitation']->business;

        $oldSessionId = session()->getId();

        if ($this->actor()?->getKey() !== $user->getKey()) {
            Auth::login($user);
        }

        session()->regenerate();

        // Phase 21 (F21.3/F19.7): the acceptance sign-in is the
        // member's first device in this shop's history.
        app(LoginHistoryRecorder::class)->rotate(
            $user,
            $oldSessionId,
            session()->getId(),
            request()->ip(),
            request()->userAgent(),
            $business,
        );
        session()->forget('url.intended');

        $dashboard = $business !== null
            ? ShopAddress::dashboardPath($business)
            : '/businesses';

        if ($twoFactor->requiresEnrollment($user) || $twoFactor->requiresChallenge($user)) {
            session()->put('url.intended', url($dashboard));

            return redirect()->route(
                $twoFactor->requiresEnrollment($user)
                    ? 'two_factor.enroll'
                    : 'two_factor.challenge',
            )->with('success', trans('members.invite_accepted'));
        }

        return redirect()->to($dashboard)
            ->with('success', trans('members.invite_accepted'));
    }

    private function byToken(string $token): ?BusinessInvitation
    {
        /** @var BusinessInvitation|null $invitation */
        $invitation = BusinessInvitation::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('token_hash', BusinessInvitation::hashToken($token))
            ->with(['business', 'role'])
            ->first();

        return $invitation;
    }

    private function roleLabel(BusinessInvitation $invitation): ?string
    {
        $role = $invitation->role;

        if ($role === null) {
            return null;
        }

        if ($role->template !== RoleTemplates::TEMPLATE_CUSTOM) {
            $label = trans('platform.role_'.$role->template);

            if ($label !== 'platform.role_'.$role->template) {
                return $label;
            }
        }

        return $role->name;
    }

    private function actor(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
