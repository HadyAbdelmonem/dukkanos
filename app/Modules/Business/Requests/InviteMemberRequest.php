<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Invite someone into a business (Phase 19, F19.1/F19.5). The
 * email may belong to an existing account or to nobody yet — the
 * account is created at acceptance. Role, branch, warehouse and
 * cash-account scope must all belong to this business. Granting
 * the Owner role additionally needs `confirm_owner` and an owner
 * actor, enforced in the action (never only in the UI).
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
            'name' => ['nullable', 'string', 'max:255'],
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
            'warehouse_id' => [
                'nullable',
                'integer',
                Rule::exists('warehouses', 'id')->where('business_id', $businessId),
            ],
            'cash_account_id' => [
                'nullable',
                'integer',
                Rule::exists('cash_accounts', 'id')->where('business_id', $businessId),
            ],
            'confirm_owner' => ['nullable', 'boolean'],
        ];
    }
}
