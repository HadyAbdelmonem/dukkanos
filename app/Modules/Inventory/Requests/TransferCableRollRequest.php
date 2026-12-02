<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The destination warehouse for a
 * cable-roll transfer (F6.12).
 */
final class TransferCableRollRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'to_warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
        ];
    }
}
