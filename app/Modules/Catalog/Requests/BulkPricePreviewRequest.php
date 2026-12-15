<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Bulk price preview/apply input (F3.3). Not final: the apply request extends it. */
class BulkPricePreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $businessId = (int) $this->route('business');

        return [
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('business_id', $businessId),
            ],
            'brand_id' => [
                'nullable',
                'integer',
                Rule::exists('brands', 'id')->where('business_id', $businessId),
            ],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
            'price_list_id' => [
                'nullable',
                'integer',
                Rule::exists('price_lists', 'id')->where('business_id', $businessId),
            ],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => [
                'integer',
                Rule::exists('products', 'id')->where('business_id', $businessId),
            ],
            'mode' => ['required', 'string', Rule::in(['percentage', 'fixed'])],
            'amount' => ['required', 'numeric', 'max:99999999999999'],
            'rounding_step' => ['required', 'numeric', 'max:99999999999999', Rule::in(['0.01', '0.05', '0.25', '0.5', '1'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
