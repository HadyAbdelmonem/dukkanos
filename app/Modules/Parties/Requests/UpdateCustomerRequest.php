<?php

declare(strict_types=1);

namespace App\Modules\Parties\Requests;

use App\Modules\Parties\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Same shape as the store request, minus
        // the opening balance (immutable — it
        // already posted its journal).
        return [
            'name' => ['required', 'string', 'max:255'],
            'group_id' => ['nullable', 'integer', 'exists:customer_groups,id'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:64'],
            'credit_limit' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'default_price_list_id' => ['nullable', 'integer', 'exists:price_lists,id'],
            'status' => ['nullable', 'string', 'in:'.Customer::STATUS_ACTIVE.','.Customer::STATUS_BLOCKED],
            'notes' => ['nullable', 'string'],
            'marketing_consent' => ['nullable', 'boolean'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:64'],
            'contacts' => ['nullable', 'array'],
            'contacts.*.name' => ['required', 'string', 'max:255'],
            'contacts.*.role' => ['nullable', 'string', 'max:128'],
            'contacts.*.phone' => ['required', 'string', 'max:32'],
            'contacts.*.email' => ['nullable', 'email', 'max:255'],
            'contacts.*.is_primary' => ['nullable', 'boolean'],
            'addresses' => ['nullable', 'array'],
            'addresses.*.label' => ['required', 'string', 'max:128'],
            'addresses.*.governorate' => ['nullable', 'string', 'max:128'],
            'addresses.*.city' => ['nullable', 'string', 'max:128'],
            'addresses.*.address' => ['nullable', 'string'],
            'addresses.*.is_default' => ['nullable', 'boolean'],
        ];
    }
}
