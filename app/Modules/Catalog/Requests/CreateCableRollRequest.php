<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreateCableRollRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $businessId = (int) $this->route('business');

        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'barcode' => [
                'nullable',
                'string',
                'max:64',
                Rule::unique('cable_rolls', 'barcode')->where('business_id', $businessId),
            ],
            'original_length_m' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'total_cost' => ['required', 'numeric', 'gte:0', 'max:999999999999'],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
            'receipt_reference' => ['nullable', 'string', 'max:64'],
            'warehouse_id' => [
                'nullable',
                'integer',
                Rule::exists('warehouses', 'id')->where('business_id', $businessId),
            ],
        ];
    }
}
