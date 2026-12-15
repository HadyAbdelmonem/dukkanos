<?php

declare(strict_types=1);

namespace App\Modules\Payments\Requests;

use App\Modules\Payments\Models\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;

final class StorePaymentMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/'],
            'name_ar' => ['required', 'string', 'max:255'],
            'name_en' => ['required', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:64'],
            'color' => ['nullable', 'string', 'max:16'],
            'is_active' => ['nullable', 'boolean'],
            'allowed_transaction_types' => ['nullable', 'array'],
            'allowed_transaction_types.*' => ['string', 'in:'.implode(',', PaymentMethod::TRANSACTION_TYPES)],
            'default_account_id' => ['nullable', 'integer', 'exists:cash_accounts,id'],
            'requires_reference' => ['nullable', 'boolean'],
            'requires_attachment' => ['nullable', 'boolean'],
            'split_eligible' => ['nullable', 'boolean'],
            'is_manual_entry' => ['nullable', 'boolean'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', 'exists:branches,id'],
            'allowed_account_ids' => ['nullable', 'array'],
            'allowed_account_ids.*' => ['integer', 'exists:cash_accounts,id'],
        ];
    }
}
