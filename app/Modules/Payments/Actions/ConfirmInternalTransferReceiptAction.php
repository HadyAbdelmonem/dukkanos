<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Actions\RecordCashMovementAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\InternalTransfer;
use App\Modules\Payments\Services\PaymentPostingService;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Confirms the receipt of an in-transit
 * transfer (F5.8, E5.15): only now is the
 * destination credited — the money moves
 * out of the 1440 clearing account and
 * onto the destination, as a balanced
 * journal + the inflow movement, in one
 * transaction.
 */
final class ConfirmInternalTransferReceiptAction extends Action
{
    protected function handle(mixed ...$args): InternalTransfer
    {
        /** @var Business $business */
        /** @var InternalTransfer $transfer */
        /** @var User $actor */
        [$business, $transfer, $actor] = $args;

        if ((int) $transfer->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'transfer' => trans('internal_transfers.transfer_foreign'),
            ]);
        }

        if ($transfer->status !== InternalTransfer::STATUS_IN_TRANSIT) {
            throw ValidationException::withMessages([
                'status' => trans('internal_transfers.not_in_transit'),
            ]);
        }

        return DB::transaction(function () use ($business, $transfer, $actor): InternalTransfer {
            $to = CashAccount::query()->lockForUpdate()->findOrFail($transfer->to_account_id);
            $from = CashAccount::query()->findOrFail($transfer->from_account_id);
            $toMethod = PaymentPostingService::methodKeyFor($to);
            $now = CarbonImmutable::now();

            app(MatrixPostingService::class)->post(
                $business, 'internal_transfer_receive', $toMethod, null,
                $transfer->amount, $transfer->currency, '1', $now,
                'internal_transfer_receive', $transfer->getKey(),
                $transfer->transfer_number, $actor, $transfer->branch_id,
            );

            app(RecordCashMovementAction::class)(
                $business, $to, CashAccountMovement::DIRECTION_IN,
                $transfer->amount, $transfer->currency, 'internal_transfer_in',
                'internal_transfer', $transfer->getKey(), $transfer->transfer_number,
                ['counterparty_id' => $from->getKey(), 'counterparty_type' => 'cash_account'],
                $actor,
            );

            $transfer->update([
                'status' => InternalTransfer::STATUS_COMPLETED,
                'received_at' => $now,
                'received_by' => $actor->getKey(),
            ]);

            AuditLogger::record('payments.transfer_received', $transfer, [
                'status' => ['old' => InternalTransfer::STATUS_IN_TRANSIT, 'new' => InternalTransfer::STATUS_COMPLETED],
                'received_by' => $actor->getKey(),
                'transfer_number' => $transfer->transfer_number,
            ], $actor, (int) $business->getKey());

            return $transfer->fresh();
        });
    }
}
