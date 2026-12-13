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
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dispatches an approved transfer (F5.8,
 * E5.14/E5.15): the money moves as paired
 * movements + balanced journals, atomically,
 * in one transaction. A direct transfer
 * credits the destination at once; an
 * in-transit transfer parks the money in
 * the 1440 clearing account and the
 * destination is credited only at receipt
 * confirmation. The fee is a separate
 * expense movement + journal. Both account
 * locks are taken in ascending id order
 * (the global lock-order ADR).
 */
final class DispatchInternalTransferAction extends Action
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

        if ($transfer->status !== InternalTransfer::STATUS_APPROVED) {
            throw ValidationException::withMessages([
                'status' => trans('internal_transfers.not_approved'),
            ]);
        }

        return DB::transaction(function () use ($business, $transfer, $actor): InternalTransfer {
            // Both locks in ascending id order, before any
            // balance check — the lock-order ADR.
            $ids = collect([$transfer->from_account_id, $transfer->to_account_id])->sort()->values()->all();

            foreach ($ids as $id) {
                CashAccount::query()->lockForUpdate()->findOrFail($id);
            }

            $from = CashAccount::query()->findOrFail($transfer->from_account_id);
            $to = CashAccount::query()->findOrFail($transfer->to_account_id);

            $fromMethod = PaymentPostingService::methodKeyFor($from);
            $toMethod = PaymentPostingService::methodKeyFor($to);
            $now = CarbonImmutable::now();

            if ($transfer->in_transit) {
                app(MatrixPostingService::class)->post(
                    $business, 'internal_transfer_dispatch', $fromMethod, null,
                    $transfer->amount, $transfer->currency, '1', $now,
                    'internal_transfer_dispatch', $transfer->getKey(),
                    $transfer->transfer_number, $actor, $transfer->branch_id,
                );
            } else {
                app(MatrixPostingService::class)->post(
                    $business, 'internal_transfer', $toMethod, $fromMethod,
                    $transfer->amount, $transfer->currency, '1', $now,
                    'internal_transfer_dispatch', $transfer->getKey(),
                    $transfer->transfer_number, $actor, $transfer->branch_id,
                );
            }

            // The outflow movement. The writer enforces the
            // negative-balance policy under the lock (E5.13).
            app(RecordCashMovementAction::class)(
                $business, $from, CashAccountMovement::DIRECTION_OUT,
                $transfer->amount, $transfer->currency, 'internal_transfer_out',
                'internal_transfer', $transfer->getKey(), $transfer->transfer_number,
                ['counterparty_id' => $to->getKey(), 'counterparty_type' => 'cash_account'],
                $actor,
            );

            if (! $transfer->in_transit) {
                app(RecordCashMovementAction::class)(
                    $business, $to, CashAccountMovement::DIRECTION_IN,
                    $transfer->amount, $transfer->currency, 'internal_transfer_in',
                    'internal_transfer', $transfer->getKey(), $transfer->transfer_number,
                    ['counterparty_id' => $from->getKey(), 'counterparty_type' => 'cash_account'],
                    $actor,
                );
            }

            // The fee is a separate expense movement + journal.
            if (BigDecimal::of($transfer->fee_amount)->isPositive()) {
                app(MatrixPostingService::class)->post(
                    $business, 'fee', $fromMethod, null,
                    $transfer->fee_amount, $transfer->currency, '1', $now,
                    'internal_transfer_fee', $transfer->getKey(),
                    $transfer->transfer_number, $actor, $transfer->branch_id,
                );

                app(RecordCashMovementAction::class)(
                    $business, $from, CashAccountMovement::DIRECTION_OUT,
                    $transfer->fee_amount, $transfer->currency, 'transfer_fee',
                    'internal_transfer', $transfer->getKey(), $transfer->transfer_number,
                    ['counterparty_id' => $to->getKey(), 'counterparty_type' => 'cash_account'],
                    $actor,
                );
            }

            $transfer->update([
                'status' => $transfer->in_transit
                    ? InternalTransfer::STATUS_IN_TRANSIT
                    : InternalTransfer::STATUS_COMPLETED,
                'dispatched_at' => $now,
                'dispatched_by' => $actor->getKey(),
            ]);

            AuditLogger::record('payments.transfer_dispatched', $transfer, [
                'status' => ['old' => InternalTransfer::STATUS_APPROVED, 'new' => $transfer->status],
                'dispatched_by' => $actor->getKey(),
                'transfer_number' => $transfer->transfer_number,
            ], $actor, (int) $business->getKey());

            return $transfer->fresh();
        });
    }
}
