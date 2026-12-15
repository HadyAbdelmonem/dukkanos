<?php

declare(strict_types=1);

namespace App\Modules\Identity\Requests;

use App\Modules\Identity\Support\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;

/** Password-reset submission (F2.1). */
final class ResetPasswordRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', PasswordPolicy::rules()],
        ];
    }
}
