<?php

declare(strict_types=1);

namespace App\Shared\Dates;

use Carbon\CarbonInterface;

/**
 * Display-only date formatting: every date a user sees is
 * dd/mm/yyyy and every datetime is dd/mm/yyyy plus the time
 * (H:i). Stored values, ISO/API/Inertia payloads, filenames,
 * cache keys, comparisons and fiscal period keys (Y-m) stay
 * exactly as they are — this helper is applied only at the
 * point a value is rendered for a human (Blade print/PDF,
 * export cells, WhatsApp/email text, backend label strings).
 *
 * String inputs are reformatted by rearranging their own
 * components; no timezone conversion is applied, so a value
 * already converted to the business timezone keeps its wall
 * time. Anything that is not a recognisable ISO date or
 * datetime is returned unchanged.
 */
final class DisplayDate
{
    public static function date(CarbonInterface|string|null $value): ?string
    {
        if ($value === null || $value === '') {
            return $value === '' ? '' : null;
        }

        if ($value instanceof CarbonInterface) {
            return $value->format('d/m/Y');
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/', $value, $m) === 1
            && self::isValidDate((int) $m[1], (int) $m[2], (int) $m[3])) {
            return "{$m[3]}/{$m[2]}/{$m[1]}";
        }

        return $value;
    }

    public static function dateTime(CarbonInterface|string|null $value): ?string
    {
        if ($value === null || $value === '') {
            return $value === '' ? '' : null;
        }

        if ($value instanceof CarbonInterface) {
            return $value->format('d/m/Y H:i');
        }

        return self::cell($value);
    }

    /**
     * One export/label cell: an exact ISO date becomes
     * dd/mm/yyyy, an exact ISO datetime becomes
     * dd/mm/yyyy H:i, everything else (money, counts,
     * document numbers, Y-m period keys, '—', null) passes
     * through untouched.
     */
    public static function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if ($value instanceof CarbonInterface) {
            return $value->format('d/m/Y H:i');
        }

        $text = (string) $value;

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m) === 1) {
            return self::isValidDate((int) $m[1], (int) $m[2], (int) $m[3])
                ? "{$m[3]}/{$m[2]}/{$m[1]}"
                : $text;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?$/', $text, $m) === 1) {
            return self::isValidDate((int) $m[1], (int) $m[2], (int) $m[3])
                ? "{$m[3]}/{$m[2]}/{$m[1]} {$m[4]}:{$m[5]}"
                : $text;
        }

        return $text;
    }

    /**
     * Translation parameters for a displayed string (e.g. an
     * alert title): ISO date/datetime values are reformatted,
     * every other parameter passes through. Stored params
     * keep their ISO values; only the rendered title changes.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public static function params(array $params): array
    {
        return array_map(
            fn (mixed $value): mixed => is_string($value) ? self::cell($value) : $value,
            $params,
        );
    }

    /**
     * A period label from two ISO dates, e.g.
     * "01/12/2026 — 03/12/2026"; a single-day period shows
     * the one date when $collapseSingleDay is set.
     */
    public static function period(string $from, string $to, bool $collapseSingleDay = false): string
    {
        $fromLabel = self::cell($from);
        $toLabel = self::cell($to);

        if ($collapseSingleDay && $from === $to) {
            return $fromLabel;
        }

        return $fromLabel.' — '.$toLabel;
    }

    private static function isValidDate(int $year, int $month, int $day): bool
    {
        return checkdate($month, $day, $year);
    }
}
