<?php

declare(strict_types=1);

namespace App\Modules\Projects\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Edits one BOQ line (Batch C): exactly the add-line fields
 * and rules. The permission check lives in the controller
 * (`projects.manage`).
 */
final class UpdateBoqLineRequest extends FormRequest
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
