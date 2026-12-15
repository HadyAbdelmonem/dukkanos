<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\FixedAsset;
use App\Modules\Accounting\Services\FixedAssetService;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Accounting\Support\PostingMatrix;
use App\Modules\Business\Actions\RecordCashMovementAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Services\PaymentPostingService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Disposes of a fixed asset (F11.5, D6) and posts its disposal
 * journal in one transaction. Legs (zero legs skipped):
 *
 *   Dr accumulated depreciation 1690 (depreciated so far)
 *   Dr the cash account's GL (sale amount, when > 0)
 *   Dr disposal loss 5320 (when book value > sale amount)
 *   Cr the asset account (cost)
 *   Cr other income 4500 (when sale amount > book value)
 *
 * The sale proceeds are a leg of this journal — the user does
 * NOT record a separate receipt. Book value is as of the last
 * POSTED depreciation; the disposal month is not depreciated
 * first. A disposed asset can never be depreciated or disposed
 * again.
 */
final class DisposeFixedAssetAction extends Action
{
    protected function handle(mixed ...$args): FixedAsset
    {
        /** @var Business $business */
        /** @var FixedAsset $asset */
        /** @var array{disposal_date: string, sale_amount: string, cash_account_id?: int|null, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $asset, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $asset->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'asset' => trans('fixed_assets.asset_foreign'),
            ]);
        }

        if ($asset->status === FixedAsset::STATUS_DISPOSED) {
            throw ValidationException::withMessages([
                'asset' => trans('fixed_assets.already_disposed'),
            ]);
        }

        $tz = $business->timezone;
        $disposalDate = CarbonImmutable::parse((string) $data['disposal_date'], $tz)->startOfDay();
        $acquisitionDate = CarbonImmutable::parse((string) $asset->acquisition_date, $tz)->startOfDay();

        if ($disposalDate->lt($acquisitionDate)) {
            throw ValidationException::withMessages([
                'disposal_date' => trans('fixed_assets.disposal_before_acquisition'),
            ]);
        }

        if ($disposalDate->toDateString() > CarbonImmutable::now($tz)->toDateString()) {
            throw ValidationException::withMessages([
                'disposal_date' => trans('fixed_assets.disposal_not_future'),
            ]);
        }

        $sale = BigDecimal::of((string) $data['sale_amount']);

        if ($sale->isNegative()) {
            throw ValidationException::withMessages([
                'sale_amount' => trans('fixed_assets.sale_not_negative'),
            ]);
        }

        $cashAccount = null;

        if ($sale->isPositive()) {
            $cashAccount = CashAccount::query()
                ->where('business_id', $businessId)
                ->where('id', (int) ($data['cash_account_id'] ?? 0))
                ->first();

            if ($cashAccount === null || $cashAccount->status !== CashAccount::STATUS_ACTIVE) {
                throw ValidationException::withMessages([
                    'cash_account_id' => trans('fixed_assets.cash_account_invalid'),
                ]);
            }

            if ($cashAccount->currency !== $business->base_currency) {
                throw ValidationException::withMessages([
                    'cash_account_id' => trans('fixed_assets.cash_account_currency'),
                ]);
            }
        }

        $bookValue = FixedAssetService::bookValue($asset);
        $accumulated = FixedAssetService::depreciatedAmount($asset);
        $cost = BigDecimal::of((string) $asset->cost);

        $loss = $bookValue->minus($sale)->isPositive() ? $bookValue->minus($sale) : BigDecimal::zero();
        $gain = $sale->minus($bookValue)->isPositive() ? $sale->minus($bookValue) : BigDecimal::zero();

        $accumulatedAccount = AccountMappingResolver::accountFor($business, 'accumulated_depreciation');
        $lossAccount = $loss->isPositive() ? AccountMappingResolver::accountFor($business, 'disposal_loss') : null;
        $gainAccount = $gain->isPositive() ? AccountMappingResolver::accountFor($business, 'other_income') : null;
        $cashGlAccount = $cashAccount !== null ? $this->cashGlAccount($business, $cashAccount) : null;

        if ($accumulatedAccount === null || ($loss->isPositive() && $lossAccount === null) || ($gain->isPositive() && $gainAccount === null)) {
            throw ValidationException::withMessages([
                'asset' => trans('accounting.opening_unmapped_role', ['role' => $accumulatedAccount === null ? 'accumulated_depreciation' : ($lossAccount === null ? 'disposal_loss' : 'other_income')]),
            ]);
        }

        /** @var list<array{gl_account_id: int, debit: string, credit: string}> $lines */
        $lines = [];

        if ($accumulated->isPositive()) {
            $lines[] = ['gl_account_id' => (int) $accumulatedAccount->getKey(), 'debit' => (string) $accumulated->toScale(4), 'credit' => '0'];
        }

        if ($cashGlAccount !== null) {
            $lines[] = ['gl_account_id' => (int) $cashGlAccount->getKey(), 'debit' => (string) $sale->toScale(4), 'credit' => '0'];
        }

        if ($loss->isPositive()) {
            $lines[] = ['gl_account_id' => (int) $lossAccount->getKey(), 'debit' => (string) $loss->toScale(4), 'credit' => '0'];
        }

        $lines[] = ['gl_account_id' => (int) $asset->asset_account_id, 'debit' => '0', 'credit' => (string) $cost->toScale(4)];

        if ($gain->isPositive()) {
            $lines[] = ['gl_account_id' => (int) $gainAccount->getKey(), 'debit' => '0', 'credit' => (string) $gain->toScale(4)];
        }

        [$number] = app(DocumentNumberService::class)->nextRaw(
            $businessId, null, 'fixed_asset_disposal', 'DIS-', 4,
        );
        $documentNumber = 'DIS-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);

        $at = $disposalDate->setTime(12, 0)->setTimezone('UTC');

        // The sale proceeds move cash: the movement lands in the
        // cash ledger and the journal posts in the same
        // transaction. A scrapped asset (sale 0) has no movement.
        if ($cashAccount !== null) {
            app(RecordCashMovementAction::class)(
                $business, $cashAccount, CashAccountMovement::DIRECTION_IN,
                (string) $sale->toScale(4), $cashAccount->currency, 'asset_disposal',
                'fixed_asset_disposal', (int) $asset->getKey(), $documentNumber,
                [
                    'transaction_at' => $at,
                    'notes' => $data['notes'] ?? null,
                ], $actor,
            );
        }

        $journal = app(PostingService::class)->post(
            $business,
            'fixed_asset_disposal',
            (int) $asset->getKey(),
            $documentNumber,
            (string) $business->base_currency,
            '1',
            $at,
            $lines,
            null,
            $actor,
        );

        $asset->update([
            'status' => FixedAsset::STATUS_DISPOSED,
            'disposed_at' => $disposalDate->toDateString(),
            'disposal_sale_amount' => (string) $sale->toScale(4),
            'disposal_journal_entry_id' => (int) $journal->getKey(),
            'notes' => $data['notes'] ?? $asset->notes,
        ]);

        AuditLogger::record('fixed_assets.disposed', $asset, [
            'name' => $asset->name,
            'book_value' => (string) $bookValue->toScale(4),
            'sale_amount' => (string) $sale->toScale(4),
            'loss' => (string) $loss->toScale(4),
            'gain' => (string) $gain->toScale(4),
            'document_number' => $documentNumber,
        ], $actor, $businessId);

        return $asset;
    }

    private function cashGlAccount(Business $business, CashAccount $account): ChartOfAccount
    {
        $method = PaymentPostingService::methodKeyFor($account);
        $role = PostingMatrix::roleForMethod($method);

        $resolved = $role !== null ? AccountMappingResolver::accountFor($business, $role) : null;

        if ($resolved === null) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('accounting.opening_unmapped_role', ['role' => (string) $role]),
            ]);
        }

        return $resolved;
    }
}
