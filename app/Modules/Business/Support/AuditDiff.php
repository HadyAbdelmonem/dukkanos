<?php

declare(strict_types=1);

namespace App\Modules\Business\Support;


use Illuminate\Support\Facades\Lang;
/**
 * Normalises an audit row's `changes` JSON into diff rows for the
 * viewer (F2.6). Pure — no database, no request — so it is
 * unit-tested directly.
 *
 * Two shapes are accepted (both already written by AuditLogger
 * call sites):
 * - before/after: `['field' => ['old' => …, 'new' => …]]` → a
 *   change row with both sides.
 * - event context: `['key' => $value]` → a context row (old
 *   empty, new = the value).
 *
 * Values are scalarised to plain strings here: `null` → `—`,
 * bool → translated yes/no, array → comma-joined items. The viewer
 * renders these strings with Vue text interpolation only —
 * never as HTML (see the escaping rule in the F2.6 plan).
 */
final class AuditDiff
{
    /**
     * @param  array<string, mixed>|null  $changes
     * @return array<int, array{field: string, field_label: string, old: string, new: string, changed: bool}>
     */
    public static function rows(?array $changes): array
    {
        if ($changes === null || $changes === []) {
            return [];
        }

        $rows = [];

        foreach ($changes as $field => $value) {
            if (is_array($value) && array_key_exists('old', $value) && array_key_exists('new', $value)) {
                $rows[] = [
                    'field' => (string) $field,
                    'field_label' => self::fieldLabel((string) $field),
                    'old' => self::stringify($value['old']),
                    'new' => self::stringify($value['new']),
                    'changed' => $value['old'] !== $value['new'],
                ];

                continue;
            }

            $rows[] = [
                'field' => (string) $field,
                'field_label' => self::fieldLabel((string) $field),
                'old' => '',
                'new' => self::stringify($value),
                'changed' => false,
            ];
        }

        return $rows;
    }

    /** Translated field name (audit.fields); unknown keys humanised. */
    private static function fieldLabel(string $field): string
    {
        if (! function_exists('app') || ! app()->bound('translator')) {
            return ucfirst(str_replace('_', ' ', $field));
        }

        /** @var array<string, string> $map */
        $map = (array) Lang::get('audit.fields');

        return $map[$field] ?? ucfirst(str_replace('_', ' ', $field));
    }

    private static function stringify(mixed $value): string
    {
        if ($value === null) {
            return '—';
        }

        if (is_bool($value)) {
            $yes = function_exists('app') && app()->bound('translator') ? trans('audit.yes') : 'Yes';
            $no = function_exists('app') && app()->bound('translator') ? trans('audit.no') : 'No';

            return $value ? $yes : $no;
        }

        if (is_array($value)) {
            return implode(', ', array_map(fn ($item) => self::stringify($item), $value));
        }

        return (string) $value;
    }
}
