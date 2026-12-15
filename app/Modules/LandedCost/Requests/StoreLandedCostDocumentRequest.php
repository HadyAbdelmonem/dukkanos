<?php

declare(strict_types=1);

namespace App\Modules\LandedCost\Requests;

use App\Modules\LandedCost\Models\LandedCostDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creates a landed-cost document (F14.5). The permission check
 * lives in the controller (`landed_cost.manage`); this request
 * only validates the shape: a supplier, an allocation method,
 * at least one component with a non-negative amount, and at
 * least one posted receipt id.
 */
final class StoreLandedCostDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'allocation_method' => ['required', 'string', Rule::in(LandedCostDocument::METHODS)],
            'notes' => ['nullable', 'string'],
            'components' => ['required', 'array', 'min:1'],
            'components.*.component_type' => ['required', 'string', Rule::in(LandedCostDocument::COMPONENT_TYPES)],
            'components.*.amount' => ['required', 'numeric', 'max:99999999999999', 'min:0'],
            'components.*.description' => ['nullable', 'string'],
            'receipt_ids' => ['required', 'array', 'min:1'],
            'receipt_ids.*' => ['required', 'integer', 'exists:purchase_receipts,id'],
        ];
    }
}
