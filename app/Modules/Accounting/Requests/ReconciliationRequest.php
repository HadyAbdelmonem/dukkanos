<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Reconciliation center filters (F11.3): an as-of Cairo
 * day (never in the future — the controller refuses that
 * with a 422) and an optional branch. Read-only, so the
 * request authorizes the same way the page does.
 */
final class ReconciliationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'as_of' => ['nullable', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'integer'],
        ];
    }
}
