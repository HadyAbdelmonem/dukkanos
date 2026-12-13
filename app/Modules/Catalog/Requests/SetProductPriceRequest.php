<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Product-price input (F3.3). The Action owns the cross-checks
 * (unit assigned to the product, variant of the product, list
 * of the business, price ≥ floor).
 */
final class SetProductPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $businessId = (int) $this->route('business');
        $productId = (int) $this->route('product');

        return [
            'variant_id' => [
                'nullable',
                'integer',
                Rule::exists('product_variants', 'id')->where('product_id', $productId),
            ],
            'unit_id' => [
                'required',
                'integer',
                Rule::exists('units', 'id')->where('business_id', $businessId),
            ],
            'price_list_id' => [
                'required',
                'integer',
                Rule::exists('price_lists', 'id')->where('business_id', $businessId),
            ],
            'price' => ['required', 'numeric', 'max:99999999999999', 'decimal:0,4', 'min:0'],
            'minimum_price' => ['nullable', 'numeric', 'max:99999999999999', 'decimal:0,4', 'min:0'],
            'target_margin_percent' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:100'],
            'min_quantity' => ['sometimes', 'numeric', 'max:99999999999999', 'decimal:0,3', 'min:1'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
