<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Requests;

use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateWarehouseRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:128'],
            'branch_id' => ['sometimes', 'integer', 'exists:branches,id'],
            'warehouse_type' => ['sometimes', 'string', Rule::in(Warehouse::TYPES)],
            // F15.3: a consignment warehouse belongs to
            // exactly one supplier — the consignor.
            'supplier_id' => ['sometimes', Rule::requiredIf(fn (): bool => $this->input('warehouse_type') === Warehouse::TYPE_CONSIGNMENT), 'nullable', 'integer', 'exists:suppliers,id'],
        ];
    }
}
