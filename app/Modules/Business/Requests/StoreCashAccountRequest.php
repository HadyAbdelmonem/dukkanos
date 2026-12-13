<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Models\CashAccount;
use App\Modules\Fx\Support\Currencies;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCashAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name_ar' => ['required', 'string', 'max:255'],
            'name_en' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:'.implode(',', CashAccount::TYPES)],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'currency' => ['required', 'string', Rule::in(array_keys(Currencies::LIST))],
            'status' => ['nullable', 'string', 'in:'.CashAccount::STATUS_ACTIVE.','.CashAccount::STATUS_FROZEN],
            'masked_identifier' => ['nullable', 'string', 'max:64'],
            'opening_balance' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'opening_date' => ['nullable', 'date'],
            'reconciliation_policy' => ['nullable', 'string', 'in:'.implode(',', CashAccount::RECONCILIATION_POLICIES)],
            'overdraft_allowed' => ['nullable', 'boolean'],
            'allowed_methods' => ['nullable', 'array'],
            'allowed_methods.*' => ['string', 'max:32'],
            'assigned_user_ids' => ['nullable', 'array'],
            'assigned_user_ids.*' => ['integer', 'exists:users,id'],
        ];
    }
}
