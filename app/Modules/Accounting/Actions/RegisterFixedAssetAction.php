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
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Services\PaymentPostingService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Registers a fixed asset (F11.5, D3) and posts its acquisition
 * journal in one transaction: Dr the category's asset account
 * (cost) / Cr the cash account's GL (paid) or Cr payables 2110
 * (bought on credit — then paid through the normal payment flow).
 *
 * The row is created FIRST, then the journal is posted with the
 * real asset id as source_id, then the row's journal id is set
 * (the F5.6 seam).
 */
final class RegisterFixedAssetAction extends Action
{
    protected function handle(mixed ...$args): FixedAsset
    {
        /** @var Business $business */
        /** @var array{name: string, category: string, acquisition_date: string, cost: string, salvage_value?: string|null, useful_life_months: int, payment: string, cash_account_id?: int|null, supplier_id?: int|null, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();
        $category = (string) $data['category'];

        if (! in_array($category, FixedAsset::CATEGORIES, true)) {
            throw ValidationException::withMessages([
                'category' => trans('fixed_assets.category_invalid'),
            ]);
        }

        $cost = BigDecimal::of((string) $data['cost']);
        $salvage = BigDecimal::of((string) ($data['salvage_value'] ?? '0'));

        if (! $cost->isPositive()) {
            throw ValidationException::withMessages([
                'cost' => trans('fixed_assets.cost_positive'),
            ]);
        }

        if ($salvage->isNegative() || $salvage->compareTo($cost) >= 0) {
            throw ValidationException::withMessages([
                'salvage_value' => trans('fixed_assets.salvage_less_than_cost'),
            ]);
        }

        $life = (int) $data['useful_life_months'];

        if ($life < 1) {
            throw ValidationException::withMessages([
                'useful_life_months' => trans('fixed_assets.life_positive'),
            ]);
        }

        $tz = $business->timezone;
        $acquisitionDate = CarbonImmutable::parse((string) $data['acquisition_date'], $tz)->startOfDay();

        if ($acquisitionDate->toDateString() > CarbonImmutable::now($tz)->toDateString()) {
            throw ValidationException::withMessages([
                'acquisition_date' => trans('fixed_assets.acquisition_not_future'),
            ]);
        }

        $account = ChartOfAccount::query()
            ->where('business_id', $businessId)
            ->where('code', FixedAssetService::CATEGORY_ACCOUNTS[$category])
            ->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                'category' => trans('accounting.opening_unmapped_role', ['role' => FixedAssetService::CATEGORY_ACCOUNTS[$category]]),
            ]);
        }

        $payment = (string) $data['payment'];
        $cashAccount = null;
        $supplier = null;

        if ($payment === 'cash') {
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
        } elseif ($payment === 'credit') {
            $supplier = Supplier::query()
                ->where('business_id', $businessId)
                ->where('id', (int) ($data['supplier_id'] ?? 0))
                ->first();

            if ($supplier === null) {
                throw ValidationException::withMessages([
                    'supplier_id' => trans('fixed_assets.supplier_invalid'),
                ]);
            }
        } else {
            throw ValidationException::withMessages([
                'payment' => trans('fixed_assets.payment_invalid'),
            ]);
        }

        $asset = FixedAsset::query()->create([
            'business_id' => $businessId,
            'name' => (string) $data['name'],
            'category' => $category,
            'asset_account_id' => (int) $account->getKey(),
            'acquisition_date' => $acquisitionDate->toDateString(),
            'cost' => (string) $cost->toScale(4),
            'salvage_value' => (string) $salvage->toScale(4),
            'useful_life_months' => $life,
            'status' => FixedAsset::STATUS_ACTIVE,
            'notes' => $data['notes'] ?? null,
            'created_by' => (int) $actor->getKey(),
        ]);

        $creditAccount = $cashAccount !== null
            ? $this->cashGlAccount($business, $cashAccount)
            : $this->roleAccount($business, 'payables');

        [$number] = app(DocumentNumberService::class)->nextRaw(
            $businessId, null, 'fixed_asset_acquisition', 'FAS-', 4,
        );
        $documentNumber = 'FAS-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);

        $at = $acquisitionDate->setTime(12, 0)->setTimezone('UTC');
        $scaled = (string) $cost->toScale(4);

        // A paid acquisition moves cash: the movement lands in the
        // cash ledger (so the account balance, the statement
        // matching and the cash flow all see it) and the journal
        // posts in the same transaction.
        if ($cashAccount !== null) {
            app(RecordCashMovementAction::class)(
                $business, $cashAccount, CashAccountMovement::DIRECTION_OUT,
                $scaled, $cashAccount->currency, 'asset_purchase',
                'fixed_asset_acquisition', (int) $asset->getKey(), $documentNumber,
                [
                    'transaction_at' => $at,
                    'notes' => $data['notes'] ?? null,
                ], $actor,
            );
        }

        $journal = app(PostingService::class)->post(
            $business,
            'fixed_asset_acquisition',
            (int) $asset->getKey(),
            $documentNumber,
            (string) $business->base_currency,
            '1',
            $at,
            [
                ['gl_account_id' => (int) $account->getKey(), 'debit' => $scaled, 'credit' => '0'],
                ['gl_account_id' => (int) $creditAccount->getKey(), 'debit' => '0', 'credit' => $scaled],
            ],
            null,
            $actor,
        );

        $asset->update(['acquisition_journal_entry_id' => (int) $journal->getKey()]);

        AuditLogger::record('fixed_assets.registered', $asset, [
            'name' => $asset->name,
            'category' => $category,
            'cost' => $scaled,
            'payment' => $payment,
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

    private function roleAccount(Business $business, string $role): ChartOfAccount
    {
        $resolved = AccountMappingResolver::accountFor($business, $role);

        if ($resolved === null) {
            throw ValidationException::withMessages([
                'payment' => trans('accounting.opening_unmapped_role', ['role' => $role]),
            ]);
        }

        return $resolved;
    }
}
