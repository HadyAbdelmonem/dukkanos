<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashReconciliation;
use App\Modules\Identity\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Creates a cash reconciliation (F5.9,
 * E5.17): the expected closing is the
 * ledger balance (F5.7) at creation, the
 * counted closing is entered by the user,
 * and the variance is counted − expected.
 * Approving a non-zero variance posts the
 * adjustment; a zero variance completes
 * with no movement and no journal.
 */
final class CreateCashReconciliationAction extends Action
{
    protected function handle(mixed ...$args): CashReconciliation
    {
        /** @var Business $business */
        /** @var User $actor */
        /** @var array{cash_account_id: int, reconciliation_date?: string|null, counted_closing: string, notes?: string|null} $data */
        [$business, $data, $actor] = $args;

        $account = CashAccount::query()->where('id', $data['cash_account_id'])->firstOrFail();

        if ((int) $account->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('statements.account_foreign'),
            ]);
        }

        $expected = BigDecimal::of(CashAccountMovement::balanceFor($account));
        $counted = BigDecimal::of($data['counted_closing']);
        $variance = $counted->minus($expected);

        return CashReconciliation::create([
            'business_id' => $business->getKey(),
            'cash_account_id' => $account->getKey(),
            'reconciliation_date' => $data['reconciliation_date'] ?? CarbonImmutable::now()->toDateString(),
            'expected_closing' => (string) $expected->toScale(4),
            'counted_closing' => (string) $counted->toScale(4),
            'variance' => (string) $variance->toScale(4),
            'status' => CashReconciliation::STATUS_DRAFT,
            'counted_by' => $actor->getKey(),
            'notes' => $data['notes'] ?? null,
        ]);
    }
}
