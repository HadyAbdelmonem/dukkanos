<?php

declare(strict_types=1);

namespace App\Modules\Projects\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Adds one BOQ line (F15.2). The permission check lives in
 * the controller (`projects.manage`); this request only
 * validates the shape: a description, a positive quantity
 * and a non-negative unit price, with an optional product
 * and unit (a line with no product is a service item).
 */
final class StoreBoqLineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'description' => ['required', 'string', 'max:500'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'quantity' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'unit_price' => ['required', 'numeric', 'max:99999999999999', 'min:0'],
        ];
    }
}
