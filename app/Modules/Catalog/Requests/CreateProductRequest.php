<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Requests;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\TaxCalculator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Product creation input (F3.1). The category must belong to this
 * business; the brand, when given, must belong to it and be active.
 * SKU is unique per business. Cross-table SKU/barcode collisions
 * (product vs variant) are checked in the Action.
 */
final class CreateProductRequest extends FormRequest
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
            'name_ar' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'category_id' => [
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
                'required',
                'string',
                'max:255',
                Rule::unique('products', 'sku')->where('business_id', $businessId),
            ],
            'barcode' => ['nullable', 'string', 'max:255'],
            'scale_item_code' => [
                'nullable',
                'string',
                'max:20',
                'regex:/^\d+$/',
                Rule::unique('products', 'scale_item_code')->where('business_id', $businessId),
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
            // Sellable immediately (Batch B): the base unit is
            // required by the create form; the backend keeps it
            // optional so import/demo creation (which attach
            // their own unit) and older clients keep working.
            // A sale price without a base unit is meaningless.
            'base_unit_id' => [
                'required_with:sale_price',
                'nullable',
                'integer',
                Rule::exists('units', 'id')->where('business_id', $businessId),
            ],
            'sale_price' => ['nullable', 'numeric', 'max:99999999999999', 'decimal:0,4', 'min:0'],
        ];
    }
}
