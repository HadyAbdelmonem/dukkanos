<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Requests;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\TaxCalculator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Product update input (F3.1). */
final class UpdateProductRequest extends FormRequest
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
            'name_ar' => ['sometimes', 'required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'category_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('categories', 'id')->where('business_id', $businessId),
            ],
            'brand_id' => [
                'nullable',
                'integer',
                Rule::exists('brands', 'id')->where('business_id', $businessId)->where('is_active', true),
            ],
            'sku' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('products', 'sku')->where('business_id', $businessId)->ignore($productId),
            ],
            'barcode' => ['nullable', 'string', 'max:255'],
            'scale_item_code' => [
                'nullable',
                'string',
                'max:20',
                'regex:/^\d+$/',
                Rule::unique('products', 'scale_item_code')->where('business_id', $businessId)->ignore($productId),
            ],
            'tax_class' => ['sometimes', 'string', Rule::in(TaxCalculator::CLASSES)],
            'product_type' => ['sometimes', 'string', Rule::in(Product::TYPES)],
            'minimum_stock' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'reorder_quantity' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'weight_kg' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'volume_m3' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'default_supplier_id' => [
                'nullable',
                'integer',
                Rule::exists('suppliers', 'id')->where('business_id', $businessId),
            ],
        ];
    }
}
