<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Requests;

use App\Modules\Catalog\Models\ProductUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Product-unit assignment input (F3.2). The factor must be a
 * positive number when given (normalised to scale 8 in the
 * service); the base-role guard lives in the Action.
 */
final class SetProductUnitRequest extends FormRequest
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
            'unit_id' => [
                'required',
                'integer',
                Rule::exists('units', 'id')->where('business_id', $businessId),
            ],
            'unit_role' => ['sometimes', 'string', Rule::in(ProductUnit::ROLES)],
            'conversion_factor' => ['nullable', 'numeric', 'max:99999999999999', 'gt:0'],
            'barcode' => ['nullable', 'string', 'max:255'],
        ];
    }
}
