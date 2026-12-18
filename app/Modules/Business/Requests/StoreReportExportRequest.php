<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Models\ReportExport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Requesting a report export (F10.4): the format plus the same
 * period/branch shape as running the report. Ordering and
 * "not in the future" rules live in the controller, where the
 * business timezone is known (the F10.1 pattern).
 */
final class StoreReportExportRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'format' => ['required', Rule::in(ReportExport::FORMATS)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            // General-ledger account filter: an export of a drilled-down
            // ledger must carry the same account as the screen.
            'account_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
