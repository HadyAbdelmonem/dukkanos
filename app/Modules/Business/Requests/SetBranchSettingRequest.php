<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Branch setting input (F2.3). */
final class SetBranchSettingRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var array<int, string> $allowed */
        $allowed = config('branch_settings.allowed_keys', []);

        return [
            'setting_key' => ['required', 'string', Rule::in($allowed)],
            'setting_value' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * A `timezone` value must be a valid IANA identifier; other keys
     * take any string.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->input('setting_key') === 'timezone' && is_string($this->input('setting_value')) && $this->input('setting_value') !== '') {
                $valid = in_array($this->input('setting_value'), timezone_identifiers_list(), true);

                if (! $valid) {
                    $validator->errors()->add('setting_value', trans('business.invalid_timezone'));
                }
            }
        });
    }
}
