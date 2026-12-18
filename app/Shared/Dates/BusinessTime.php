<?php

declare(strict_types=1);

namespace App\Shared\Dates;

use Carbon\CarbonInterface;

/**
 * The one timezone every screen shows times in (18 Dec 2026).
 *
 * Stored values stay UTC — only the rendered value moves. The
 * tenant middleware sets the timezone once the business is
 * resolved, so a list, the document page, the printed sheet and
 * the receipt all read the same clock and cannot disagree.
 *
 * Wall-time strings are returned without a zone suffix: the UI
 * parses them as written and prints them as written, so a screen
 * shows the branch's clock whatever timezone the browser is in.
 */
final class BusinessTime
{
    private static ?string $timezone = null;

    /** Set by the request that resolved a business; null clears it. */
    public static function use(?string $timezone): void
    {
        self::$timezone = $timezone !== null && $timezone !== '' ? $timezone : null;
    }

    public static function timezone(): string
    {
        return self::$timezone ?? (string) config('app.timezone');
    }

    public static function carbon(?CarbonInterface $value): ?CarbonInterface
    {
        return $value?->copy()->setTimezone(self::timezone());
    }

    /** A datetime for a UI payload: wall time, no zone suffix. */
    public static function wall(?CarbonInterface $value): ?string
    {
        return $value?->copy()->setTimezone(self::timezone())->format('Y-m-d H:i:s');
    }

    /** A date for a UI payload, taken from the branch's clock. */
    public static function wallDate(?CarbonInterface $value): ?string
    {
        return $value?->copy()->setTimezone(self::timezone())->toDateString();
    }
}
