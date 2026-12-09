<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\InternalTransfer;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * Creates an internal transfer (F5.8). The
 * money does NOT move here — dispatch moves
 * it. The F2.9 approval rule for
 * `cash_transfer` decides the status: below
 * the threshold (or no enabled rule) the
 * transfer is auto-approved; at or above it
 * the transfer waits for approval.
 */
final class CreateInternalTransferAction extends Action
{
    protected function handle(mixed ...$args): InternalTransfer
    {
        /** @var Business $business */
        /** @var User $actor */
        /** @var array{from_account_id: int, to_account_id: int, amount: string, fee_amount?: string|null, currency?: string|null, in_transit?: bool, branch_id?: int|null, notes?: string|null, transfer_date?: string|null} $data */
        [$business, $data, $actor] = $args;

        $from = CashAccount::query()->where('id', $data['from_account_id'])->firstOrFail();
        $to = CashAccount::query()->where('id', $data['to_account_id'])->firstOrFail();

        if ((int) $from->business_id !== (int) $business->getKey() || (int) $to->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'from_account_id' => trans('internal_transfers.account_foreign'),
            ]);
        }

        if ($from->getKey() === $to->getKey()) {
            throw ValidationException::withMessages([
                'to_account_id' => trans('internal_transfers.same_account'),
            ]);
        }

        if ($from->status !== CashAccount::STATUS_ACTIVE || $to->status !== CashAccount::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'from_account_id' => trans('internal_transfers.account_not_active'),
            ]);
        }

        $amount = BigDecimal::of($data['amount']);

        if (! $amount->isPositive()) {
            throw ValidationException::withMessages([
                'amount' => trans('internal_transfers.amount_positive'),
            ]);
        }

        $fee = BigDecimal::of($data['fee_amount'] ?? '0');

        if ($fee->isNegative()) {
            throw ValidationException::withMessages([
                'fee_amount' => trans('internal_transfers.fee_positive'),
            ]);
        }

        $currency = $data['currency'] ?? $from->currency;

        if ($currency !== $from->currency || $currency !== $to->currency) {
            throw ValidationException::withMessages([
                'currency' => trans('internal_transfers.currency_mismatch'),
            ]);
        }

        $status = $this->needsApproval($business, $amount)
            ? InternalTransfer::STATUS_PENDING_APPROVAL
            : InternalTransfer::STATUS_APPROVED;

        return InternalTransfer::create([
            'business_id' => $business->getKey(),
            'branch_id' => $data['branch_id'] ?? null,
            'from_account_id' => $from->getKey(),
            'to_account_id' => $to->getKey(),
            'transfer_number' => app(DocumentNumberService::class)->next(
                (int) $business->getKey(),
                null,
                'internal_transfer',
                'TRF-',
            ),
            'amount' => (string) $amount->toScale(4),
            'fee_amount' => (string) $fee->toScale(4),
            'currency' => $currency,
            'in_transit' => (bool) ($data['in_transit'] ?? false),
            'status' => $status,
            'created_by' => $actor->getKey(),
            'notes' => $data['notes'] ?? null,
            'transfer_date' => $data['transfer_date'] ?? null,
        ]);
    }

    private function needsApproval(Business $business, BigDecimal $amount): bool
    {
        $rule = ApprovalRule::query()
            ->where('business_id', $business->getKey())
            ->where('action', ApprovalRule::ACTION_CASH_TRANSFER)
            ->where('enabled', true)
            ->first();

        if ($rule === null) {
            return false;
        }

        // A null threshold means approval is
        // always required (the F2.9 rule).
        if ($rule->threshold_amount === null) {
            return true;
        }

        return $amount->compareTo(BigDecimal::of($rule->threshold_amount)) >= 0;
    }
}
