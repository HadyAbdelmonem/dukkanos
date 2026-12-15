<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edit a member's role/scopes (Settings/rest Batch A). Same scope
 * rules as InviteMemberRequest: role, branch and cash account must
 * belong to this business, so a foreign id fails validation on its
 * own field (shown inline in the edit form).
 */
final class UpdateMemberRequest extends FormRequest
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
            // Explicit confirmation when granting the Owner role
            // (Phase 19, F19.5); enforced in the action.
            'confirm_owner' => ['nullable', 'boolean'],
        ];
    }
}
