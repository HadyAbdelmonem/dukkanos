<?php

declare(strict_types=1);

namespace App\Modules\Identity\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\ChangePasswordAction;
use App\Modules\Identity\Actions\UpdateProfileAction;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Requests\ChangePasswordRequest;
use App\Modules\Identity\Requests\UpdateProfileRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Profile screens (F2.1). Thin controller: validate, call one Action,
 * redirect with a flash message.
 */
final class ProfileController extends Controller
{
    public function edit(): Response
    {
        $user = $this->user();

        $memberships = BusinessMember::query()
            ->where('user_id', $user->getKey())
            ->with(['business:id,name', 'roles:id,name'])
            ->get()
            ->map(fn (BusinessMember $member): array => [
                'business' => $member->business?->name,
                'status' => (string) $member->status,
                'roles' => $member->roles->pluck('name')->all(),
            ])
            ->values()
            ->all();

        return Inertia::render('Profile/Edit', [
            'user' => [
                'id' => $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'created_at' => $user->created_at?->toIso8601String(),
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            ],
            'memberships' => $memberships,
        ]);
    }

    public function update(
        UpdateProfileRequest $request,
        UpdateProfileAction $action,
    ): RedirectResponse {
        $action($this->user(), $request->validated());

        return back()->with('success', trans('auth.profile_updated'));
    }

    public function updatePassword(
        ChangePasswordRequest $request,
        ChangePasswordAction $action,
    ): RedirectResponse {
        $action($this->user(), $request->validated('password'));

        return back()->with('success', trans('auth.password_changed'));
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
