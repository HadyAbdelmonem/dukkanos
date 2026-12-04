<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\FixedAsset;
use App\Modules\Accounting\Models\FixedAssetDepreciation;
use App\Modules\Accounting\Services\FixedAssetService;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Runs straight-line depreciation for one past month (F11.5,
 * D4/D5): one journal per depreciable asset — Dr depreciation
 * expense 5310 / Cr accumulated depreciation 1690 — plus a
 * `fixed_asset_depreciations` row. A second run for the same
 * month posts nothing (the row check is the guard, the unique
 * index is the backstop). Only PAST months may be run: a
 * depreciation journal is dated the last day of its month, and
 * a current-month run would post a future-dated journal.
 */
final class RunDepreciationAction extends Action
{
    /** @return list<FixedAssetDepreciation> */
    protected function handle(mixed ...$args): array
    {
        /** @var Business $business */
        /** @var string $period */
        /** @var User $actor */
        [$business, $period, $actor] = $args;

        $period = (string) $period;

        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            throw ValidationException::withMessages([
                'period' => trans('fixed_assets.period_invalid'),
            ]);
        }

        $tz = $business->timezone;
        $currentMonth = CarbonImmutable::now($tz)->format('Y-m');

        if ($period >= $currentMonth) {
            throw ValidationException::withMessages([
                'period' => trans('fixed_assets.period_must_be_past'),
            ]);
        }

        $expense = AccountMappingResolver::accountFor($business, 'depreciation_expense');
        $accumulated = AccountMappingResolver::accountFor($business, 'accumulated_depreciation');

        if ($expense === null || $accumulated === null) {
            throw ValidationException::withMessages([
                'period' => trans('accounting.opening_unmapped_role', ['role' => $expense === null ? 'depreciation_expense' : 'accumulated_depreciation']),
            ]);
        }

        $at = CarbonImmutable::parse($period.'-01', $tz)
            ->endOfMonth()
            ->setTime(12, 0)
            ->setTimezone('UTC');

        /** @var list<FixedAssetDepreciation> $posted */
        $posted = [];

        $assets = FixedAsset::query()
            ->where('business_id', (int) $business->getKey())
            ->where('status', FixedAsset::STATUS_ACTIVE)
            ->orderBy('id')
            ->get();

        foreach ($assets as $asset) {
            if (! FixedAssetService::isDepreciable($asset, $period)) {
                continue;
            }

            $amount = FixedAssetService::amountForPeriod($asset, $period);
            $scaled = (string) $amount->toScale(4);

            // The depreciation row is created FIRST, then the journal
            // is posted with the ROW id as source_id: PostingService
            // allows exactly one journal per (source_type, source_id),
            // and one asset is depreciated for many months — the
            // asset id alone would collide on the second month
            // (the F5.6 seam).
            $row = FixedAssetDepreciation::query()->create([
                'fixed_asset_id' => (int) $asset->getKey(),
                'period' => $period,
                'amount' => $scaled,
                'journal_entry_id' => null,
            ]);

            [$number] = app(DocumentNumberService::class)->nextRaw(
                (int) $business->getKey(), null, 'fixed_asset_depreciation', 'DEP-', 4,
            );
            $documentNumber = 'DEP-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);

            $journal = app(PostingService::class)->post(
                $business,
                'fixed_asset_depreciation',
                (int) $row->getKey(),
                $documentNumber,
                (string) $business->base_currency,
                '1',
                $at,
                [
                    ['gl_account_id' => (int) $expense->getKey(), 'debit' => $scaled, 'credit' => '0'],
                    ['gl_account_id' => (int) $accumulated->getKey(), 'debit' => '0', 'credit' => $scaled],
                ],
                null,
                $actor,
            );

            $row->update(['journal_entry_id' => (int) $journal->getKey()]);

            $posted[] = $row;

            if (FixedAssetService::depreciatedMonths($asset->fresh()) >= (int) $asset->useful_life_months) {
                $asset->update(['status' => FixedAsset::STATUS_FULLY_DEPRECIATED]);
            }
        }

        if ($posted !== []) {
            AuditLogger::record('fixed_assets.depreciation_run', null, [
                'period' => $period,
                'assets' => count($posted),
                'total' => (string) collect($posted)
                    ->reduce(
                        fn (BigDecimal $carry, FixedAssetDepreciation $row): BigDecimal => $carry->plus(BigDecimal::of((string) $row->amount)),
                        BigDecimal::zero(),
                    )->toScale(4),
            ], $actor, (int) $business->getKey());
        }

        return $posted;
    }
}
