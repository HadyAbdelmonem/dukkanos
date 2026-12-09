<?php

declare(strict_types=1);

namespace App\Modules\Business\Support;

/**
 * Typed branch-setting metadata (Settings/rest Batch B): turns the
 * `config/branch_settings.php` definitions into the Arabic label,
 * hint, input type and option list the branch page renders, so a
 * raw English setting_key never reaches the user.
 */
final class BranchSettingDefinitions
{
    /**
     * @return list<array{key: string, type: string, label: string, hint: string|null, options: list<array{value: string, label: string}>}>
     */
    public static function all(): array
    {
        /** @var array<string, array<string, mixed>> $definitions */
        $definitions = config('branch_settings.definitions', []);

        $rows = [];

        foreach ($definitions as $key => $definition) {
            $rows[] = [
                'key' => $key,
                'type' => is_string($definition['type'] ?? null) ? $definition['type'] : 'text',
                'label' => self::labelFor($key),
                'hint' => is_string($definition['hint_key'] ?? null)
                    ? trans($definition['hint_key'])
                    : null,
                'options' => self::optionsFor($definition),
            ];
        }

        return $rows;
    }

    /** Arabic label for one key; unknown keys fall back to the key. */
    public static function labelFor(string $key): string
    {
        /** @var array<string, mixed>|null $definition */
        $definition = config("branch_settings.definitions.{$key}");

        if (is_array($definition) && is_string($definition['label_key'] ?? null)) {
            return trans($definition['label_key']);
        }

        return $key;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return list<array{value: string, label: string}>
     */
    private static function optionsFor(array $definition): array
    {
        if (($definition['options_source'] ?? null) === 'timezones') {
            return array_map(
                fn (string $zone): array => ['value' => $zone, 'label' => $zone],
                timezone_identifiers_list(),
            );
        }

        /** @var array<int, string> $options */
        $options = is_array($definition['options'] ?? null) ? $definition['options'] : [];

        return array_map(
            fn (string $option): array => ['value' => $option, 'label' => $option],
            array_values(array_filter($options, 'is_string')),
        );
    }
}
