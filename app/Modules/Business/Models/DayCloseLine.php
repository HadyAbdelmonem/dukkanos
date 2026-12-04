<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Business\Support\DayCloseCategory;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line per cash account on a day close (F9.8, E9.13/E9.14).
 * `categories` is the frozen snapshot: a map of category name to
 * SIGNED decimal string (outflows negative), so expected_close ==
 * opening_balance + Σ categories exactly. `actual_close` is the
 * counted/statement balance typed by the closer (null = unmeasured,
 * not zero); `variance` is stored as actual − expected.
 *
 * @property int $id
 * @property int $day_close_id
 * @property int $cash_account_id
 * @property int|null $branch_id
 * @property string $opening_balance
 * @property string $expected_close
 * @property string|null $actual_close
 * @property string|null $variance
 * @property array<string, string> $categories
 */
#[Fillable(['day_close_id', 'cash_account_id', 'branch_id', 'opening_balance', 'expected_close', 'actual_close', 'variance', 'categories'])]
final class DayCloseLine extends Model
{
    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:4',
            'expected_close' => 'decimal:4',
            'actual_close' => 'decimal:4',
            'variance' => 'decimal:4',
            'categories' => 'array',
        ];
    }

    /**
     * Categories in the canonical display order. MySQL re-sorts
     * JSON object keys on write (by key length, then
     * lexicographically), so the stored order is engine-dependent
     * — the frozen snapshot's TOTALS are identical on every
     * engine, but its key order is not. The read side imposes
     * the DayCloseCategory::CATEGORIES order, so the UI, the
     * drill-down and the tests see the same order on SQLite
     * and on MySQL 8.4 (CI #15: the raw stored order came back
     * refunds-first). The `array` cast still applies on write;
     * this get-only accessor replaces it on read, so the raw
     * value here is the JSON string (or an array when the
     * attribute was set in-memory).
     *
     * @return Attribute<array<string, string>, never>
     */
    protected function categories(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value): array {
                /** @var array<string, string> $decoded */
                $decoded = is_string($value)
                    ? (json_decode($value, true) ?? [])
                    : (is_array($value) ? $value : []);

                $order = array_flip(DayCloseCategory::CATEGORIES);

                uksort($decoded, fn (string $a, string $b): int => ($order[$a] ?? 999) <=> ($order[$b] ?? 999));

                return $decoded;
            },
        );
    }

    /** @return BelongsTo<DayClose, $this> */
    public function dayClose(): BelongsTo
    {
        return $this->belongsTo(DayClose::class);
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }

    /** The signed total of one category on this line (0 when absent). */
    public function categoryTotal(string $category): string
    {
        /** @var array<string, string> $categories */
        $categories = $this->categories ?? [];

        return BigDecimal::of($categories[$category] ?? '0')
            ->toScale(4, RoundingMode::HalfUp)
            ->__toString();
    }
}
