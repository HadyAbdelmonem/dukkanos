<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Requests;

use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreWarehouseRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:128'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'warehouse_type' => ['nullable', 'string', Rule::in(Warehouse::TYPES)],
            // F15.3: a consignment warehouse belongs to
            // exactly one supplier — the consignor.
            'supplier_id' => [Rule::requiredIf(fn (): bool => $this->input('warehouse_type') === Warehouse::TYPE_CONSIGNMENT), 'nullable', 'integer', 'exists:suppliers,id'],
        ];
    }
}
