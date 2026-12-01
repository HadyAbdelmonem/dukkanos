<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Invite a user into a business (F2.4). The role must belong to
 * this business; the branch (when given) must belong to it too.
 * The invited email must belong to an existing user — checked in
 * the Action, not here, so the error message stays specific.
 */
final class InviteMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // The route parameter is the raw id (no route-model binding
        // for module models — controllers resolve it themselves).
        $businessId = (int) $this->route('business');

        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'role_id' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')->where('business_id', $businessId),
            ],
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')->where('business_id', $businessId),
            ],
            'cash_account_id' => [
                'nullable',
                'integer',
                Rule::exists('cash_accounts', 'id')->where('business_id', $businessId),
            ],
        ];
    }
}
