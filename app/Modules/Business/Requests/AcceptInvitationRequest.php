<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Identity\Support\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Accept an invitation (Phase 19, F19.3). The password is only
 * required on the new-account path; whether it is required at
 * all is decided in the action from the invitation state, so the
 * rule here is: when a password is supplied it must satisfy the
 * same policy as reset/2FA setup and match its confirmation.
 * The email is read-only in the UI but still validated against
 * the invitation in the action (wrong-email refusal).
 */
final class AcceptInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'confirmed', PasswordPolicy::rules()],
        ];
    }
}
