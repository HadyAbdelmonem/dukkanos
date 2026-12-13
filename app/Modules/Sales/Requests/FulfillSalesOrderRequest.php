<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A fulfillment names the quantities per
 * order line (in the line's unit) and,
 * optionally, the cable roll per line and
 * the warehouse (required when the order
 * names none). The approval is the inline
 * manager approval for a price violation
 * on the re-priced invoice.
 */
final class FulfillSalesOrderRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
            'approval' => ['nullable', 'array'],
            'approval.approver_email' => ['required_with:approval', 'string', 'email', 'max:255'],
            'approval.approver_password' => ['required_with:approval', 'string', 'max:255'],
            'approval.reason' => ['required_with:approval', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.sales_order_line_id' => ['required', 'integer', 'exists:sales_order_lines,id'],
            'lines.*.unit_quantity' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'lines.*.cable_roll_id' => ['nullable', 'integer', 'exists:cable_rolls,id'],
        ];
    }
}
