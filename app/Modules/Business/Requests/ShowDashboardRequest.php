<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Viewing the dashboard asks only for the period (Cairo Y-m-d
 * dates, both optional — default is today) and an optional branch.
 * Only the shape is validated here. The ordering (from <= to) and
 * the "not in the future" rule live in the controller, where the
 * business timezone is known: Laravel's `before_or_equal:today`
 * would judge against the app timezone (UTC), and at 01:00 Cairo
 * the Cairo "today" is still UTC "tomorrow" (the F9.3 lesson).
 */
final class ShowDashboardRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
