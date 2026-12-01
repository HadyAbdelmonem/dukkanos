<?php

declare(strict_types=1);

namespace App\Modules\Identity\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Challenge input (F2.2): a 6-digit TOTP code or an 11-character
 * recovery code (`XXXXX-XXXXX`). Which one it is is decided by the
 * service, not the client.
 */
final class VerifyTwoFactorChallengeRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'min:6', 'max:11'],
        ];
    }
}
