<?php

declare(strict_types=1);

namespace App\Modules\Identity\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\ConfirmTwoFactorEnrollmentAction;
use App\Modules\Identity\Actions\DisableTwoFactorAction;
use App\Modules\Identity\Actions\RegenerateRecoveryCodesAction;
use App\Modules\Identity\Actions\VerifyTwoFactorChallengeAction;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Requests\ConfirmTwoFactorRequest;
use App\Modules\Identity\Requests\DisableTwoFactorRequest;
use App\Modules\Identity\Requests\RegenerateRecoveryCodesRequest;
use App\Modules\Identity\Requests\VerifyTwoFactorChallengeRequest;
use App\Modules\Identity\Services\PostLoginLanding;
use App\Modules\Identity\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Two-factor auth screens (F2.2). Thin controller: validate (Form
 * Request), call one Action, render or redirect.
 *
 * The recovery codes are rendered once, as Inertia props on the
 * confirmation/regeneration response — they are never stored in
 * plaintext and no later page shows them again.
 */
final class TwoFactorController extends Controller
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public function enroll(): Response|RedirectResponse
    {
        $user = $this->user();

        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('two_factor.manage');
        }

        $secret = $this->twoFactor->beginEnrollment($user);

        return Inertia::render('TwoFactor/Enroll', [
            'qrUrl' => $this->twoFactor->otpauthUrl($user, $secret),
            'secret' => $secret,
        ]);
    }

    public function confirm(
        ConfirmTwoFactorRequest $request,
        ConfirmTwoFactorEnrollmentAction $action,
    ): Response {
        $codes = $action($this->user(), $request->validated('code'));

        return Inertia::render('TwoFactor/RecoveryCodes', [
            'recoveryCodes' => $codes,
        ]);
    }

    public function challenge(Request $request): Response|RedirectResponse
    {
        if (! $this->twoFactor->requiresChallenge($this->user())) {
            return redirect()->to(
                app(PostLoginLanding::class)->intendedPath($request, $this->user()),
            );
        }

        return Inertia::render('TwoFactor/Challenge');
    }

    public function verifyChallenge(
        VerifyTwoFactorChallengeRequest $request,
        VerifyTwoFactorChallengeAction $action,
    ): RedirectResponse {
        $action($this->user(), $request->validated('code'));

        // Phase 18 (F18.5): the intended URL stored at sign-in
        // (shop dashboard / console / deep link), else landing.
        return redirect()->to(
            app(PostLoginLanding::class)->intendedPath($request, $this->user()),
        );
    }

    public function manage(): Response
    {
        $user = $this->user();

        return Inertia::render('TwoFactor/Manage', [
            'enabled' => $user->hasTwoFactorEnabled(),
            'confirmedAt' => $user->two_factor_confirmed_at?->toDateTimeString(),
            'recoveryCodesRemaining' => count($user->two_factor_recovery_codes ?? []),
        ]);
    }

    public function disable(
        DisableTwoFactorRequest $request,
        DisableTwoFactorAction $action,
    ): RedirectResponse {
        $action($this->user());

        return redirect()->route('two_factor.manage')
            ->with('success', trans('two_factor.disabled_success'));
    }

    public function regenerate(
        RegenerateRecoveryCodesRequest $request,
        RegenerateRecoveryCodesAction $action,
    ): Response {
        $codes = $action($this->user());

        return Inertia::render('TwoFactor/RecoveryCodes', [
            'recoveryCodes' => $codes,
        ]);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
