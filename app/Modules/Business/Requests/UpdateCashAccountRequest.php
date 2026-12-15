<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Models\CashAccount;
use App\Modules\Fx\Support\Currencies;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateCashAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name_ar' => ['sometimes', 'string', 'max:255'],
            'name_en' => ['sometimes', 'string', 'max:255'],
            'type' => ['sometimes', 'string', 'in:'.implode(',', CashAccount::TYPES)],
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'currency' => ['sometimes', 'string', Rule::in(array_keys(Currencies::LIST))],
            'masked_identifier' => ['sometimes', 'nullable', 'string', 'max:64'],
            'reconciliation_policy' => ['sometimes', 'string', 'in:'.implode(',', CashAccount::RECONCILIATION_POLICIES)],
            'overdraft_allowed' => ['sometimes', 'boolean'],
            'allowed_methods' => ['sometimes', 'nullable', 'array'],
            'allowed_methods.*' => ['string', 'max:32'],
            'assigned_user_ids' => ['sometimes', 'nullable', 'array'],
            'assigned_user_ids.*' => ['integer', 'exists:users,id'],
        ];
    }
}
