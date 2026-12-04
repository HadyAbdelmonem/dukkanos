<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Running a report asks only for the period (Cairo Y-m-d
 * dates, both optional — default is the current month to today)
 * and an optional branch. Only the shape is validated here; the
 * ordering and "not in the future" rules live in the controller,
 * where the business timezone is known (the F10.1 pattern).
 */
final class ShowReportRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            // General-ledger account filter (F11.1 drill-down).
            'account_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
