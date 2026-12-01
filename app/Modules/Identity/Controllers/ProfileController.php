<?php

declare(strict_types=1);

namespace App\Modules\Identity\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\ChangePasswordAction;
use App\Modules\Identity\Actions\UpdateProfileAction;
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
        return Inertia::render('Profile/Edit', [
            'user' => $this->user()->only(['id', 'name', 'email']),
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
