<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Branch setting input (F2.3). The value is validated against the
 * type declared for its key in `config/branch_settings.php`
 * (select options / number / boolean / text); an empty value clears
 * the override and inherits the business setting.
 */
final class SetBranchSettingRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var array<int, string> $allowed */
        $allowed = config('branch_settings.allowed_keys', []);

        return [
            'setting_key' => ['required', 'string', Rule::in($allowed)],
            'setting_value' => ['nullable'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator): void {
            $key = $this->input('setting_key');
            $value = $this->input('setting_value');

            if (! is_string($key) || $value === null || $value === '') {
                return;
            }

            /** @var array<string, mixed>|null $definition */
            $definition = config("branch_settings.definitions.{$key}");
            $type = is_array($definition) && is_string($definition['type'] ?? null)
                ? $definition['type']
                : 'text';

            $valid = match ($type) {
                'select' => is_string($value) && $this->isAllowedOption($definition ?? [], $value),
                'number' => is_numeric($value),
                'boolean' => in_array($value, [true, false, 0, 1, '0', '1'], true),
                default => is_string($value) && mb_strlen($value) <= 255,
            };

            if (! $valid) {
                $validator->errors()->add(
                    'setting_value',
                    $key === 'timezone'
                        ? trans('business.invalid_timezone')
                        : trans('business.branch_setting_invalid_value'),
                );
            }
        });
    }

    /** @param array<string, mixed> $definition */
    private function isAllowedOption(array $definition, string $value): bool
    {
        if (($definition['options_source'] ?? null) === 'timezones') {
            return in_array($value, timezone_identifiers_list(), true);
        }

        /** @var array<int, mixed> $options */
        $options = is_array($definition['options'] ?? null) ? $definition['options'] : [];

        return in_array($value, $options, true);
    }
}
