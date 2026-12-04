<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Models\SupportReport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Files an in-app bug report (F12.14). The permission check
 * lives in the controller (support.report); this request only
 * validates the shape. The diagnostics (request id, app version,
 * user agent) are captured by the controller/service, never
 * trusted from the payload.
 */
final class StoreSupportReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'page' => ['nullable', 'string', 'max:500'],
            'severity' => ['required', 'string', Rule::in(SupportReport::SEVERITIES)],
        ];
    }
}
