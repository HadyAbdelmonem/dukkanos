<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Branch update input (F2.3). */
final class UpdateBranchRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name_ar' => ['sometimes', 'string', 'max:255'],
            'name_en' => ['sometimes', 'string', 'max:255'],
        ];
    }
}
