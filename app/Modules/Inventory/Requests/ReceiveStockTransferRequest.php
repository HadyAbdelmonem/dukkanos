<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ReceiveStockTransferRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'receipts' => ['required', 'array'],
            'receipts.*.received_quantity' => ['required', 'numeric', 'max:99999999999999', 'gte:0'],
            'receipts.*.damaged_quantity' => ['required', 'numeric', 'max:99999999999999', 'gte:0'],
            'receipts.*.quarantined_quantity' => ['required', 'numeric', 'max:99999999999999', 'gte:0'],
        ];
    }
}
