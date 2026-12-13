<?php

declare(strict_types=1);

namespace App\Modules\Parties\Requests;

use App\Modules\Parties\Models\Supplier;
use Illuminate\Foundation\Http\FormRequest;

final class StoreSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'tax_id' => ['nullable', 'string', 'max:64'],
            'bank_account' => ['nullable', 'string', 'max:128'],
            'group_name' => ['nullable', 'string', 'max:128'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'status' => ['nullable', 'string', 'in:'.Supplier::STATUS_ACTIVE.','.Supplier::STATUS_BLOCKED],
            'notes' => ['nullable', 'string'],
            'opening_balance' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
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
