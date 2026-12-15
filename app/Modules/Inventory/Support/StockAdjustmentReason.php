<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Support;

/**
 * The allowed stock-adjustment reasons
 * (F6.4). The reason is stored on the
 * adjustment record and in the journal's
 * notes.
 */
final class StockAdjustmentReason
{
    public const DAMAGE = 'damage';

    public const THEFT = 'theft';

    public const FOUND = 'found';

    public const EXPIRED = 'expired';

    public const COUNT_VARIANCE = 'count_variance';

    public const OTHER = 'other';

    public const SCRAP = 'scrap';

    public const RETURN = 'return';

    /** @var list<string> */
    public const REASONS = [
        self::DAMAGE,
        self::THEFT,
        self::FOUND,
        self::EXPIRED,
        self::COUNT_VARIANCE,
        self::OTHER,
        self::SCRAP,
        self::RETURN,
    ];
}
