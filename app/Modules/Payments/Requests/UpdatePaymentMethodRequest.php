<?php

declare(strict_types=1);

namespace App\Modules\Payments\Requests;

use App\Modules\Payments\Models\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;

final class UpdatePaymentMethodRequest extends FormRequest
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
            'icon' => ['sometimes', 'nullable', 'string', 'max:64'],
            'color' => ['sometimes', 'nullable', 'string', 'max:16'],
            'allowed_transaction_types' => ['sometimes', 'nullable', 'array'],
            'allowed_transaction_types.*' => ['string', 'in:'.implode(',', PaymentMethod::TRANSACTION_TYPES)],
            'default_account_id' => ['sometimes', 'nullable', 'integer', 'exists:cash_accounts,id'],
            'requires_reference' => ['sometimes', 'boolean'],
            'requires_attachment' => ['sometimes', 'boolean'],
            'split_eligible' => ['sometimes', 'boolean'],
            'is_manual_entry' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'branch_ids' => ['sometimes', 'nullable', 'array'],
            'branch_ids.*' => ['integer', 'exists:branches,id'],
            'allowed_account_ids' => ['sometimes', 'nullable', 'array'],
            'allowed_account_ids.*' => ['integer', 'exists:cash_accounts,id'],
        ];
    }
}
