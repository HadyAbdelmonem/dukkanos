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
use App\Shared\Sequences\DocumentNumberService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reverses a completed transfer (F5.8,
 * E5.14): a reversal transfer row is
 * created (from/to swapped, already
 * completed), the opposite journals are
 * posted, the opposite movements are
 * written, and the originals are marked
 * reversed — never edited or deleted.
 * The fee is NOT reversed: it is a real
 * expense that already happened. A second
 * reversal is refused.
 */
final class ReverseInternalTransferAction extends Action
{
    protected function handle(mixed ...$args): InternalTransfer
    {
        /** @var Business $business */
        /** @var InternalTransfer $transfer */
        /** @var User $actor */
        [$business, $transfer, $actor] = $args;
        $reason = $args[3] ?? null;

        if ((int) $transfer->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'transfer' => trans('internal_transfers.transfer_foreign'),
            ]);
        }

        if ($transfer->status !== InternalTransfer::STATUS_COMPLETED) {
            throw ValidationException::withMessages([
                'status' => trans('internal_transfers.not_completed'),
            ]);
        }

        return DB::transaction(function () use ($business, $transfer, $actor, $reason): InternalTransfer {
            $from = CashAccount::query()->findOrFail($transfer->from_account_id);
            $to = CashAccount::query()->findOrFail($transfer->to_account_id);
            $fromMethod = PaymentPostingService::methodKeyFor($from);
            $toMethod = PaymentPostingService::methodKeyFor($to);
            $now = CarbonImmutable::now();

            $reversal = InternalTransfer::create([
                'business_id' => $business->getKey(),
                'branch_id' => $transfer->branch_id,
                'from_account_id' => $to->getKey(),
                'to_account_id' => $from->getKey(),
                'transfer_number' => app(DocumentNumberService::class)->next(
                    (int) $business->getKey(),
                    null,
                    'internal_transfer',
                    'TRF-',
                ),
                'amount' => $transfer->amount,
                'fee_amount' => '0.0000',
                'currency' => $transfer->currency,
                'in_transit' => false,
                'status' => InternalTransfer::STATUS_COMPLETED,
                'dispatched_at' => $now,
                'dispatched_by' => $actor->getKey(),
                'created_by' => $actor->getKey(),
                'notes' => trans('internal_transfers.reversal_of', ['number' => $transfer->transfer_number]),
            ]);

            $matrix = app(MatrixPostingService::class);

            if ($transfer->in_transit) {
                // Undo the receipt leg first, then the dispatch leg:
                // destination → in-transit → source.
                $matrix->post(
                    $business, 'internal_transfer_dispatch', $toMethod, null,
                    $transfer->amount, $transfer->currency, '1', $now,
                    'internal_transfer_dispatch', $reversal->getKey(),
                    $reversal->transfer_number, $actor, $transfer->branch_id,
                );
                $matrix->post(
                    $business, 'internal_transfer_receive', $fromMethod, null,
                    $transfer->amount, $transfer->currency, '1', $now,
                    'internal_transfer_receive', $reversal->getKey(),
                    $reversal->transfer_number, $actor, $transfer->branch_id,
                );
            } else {
                $matrix->post(
                    $business, 'internal_transfer', $fromMethod, $toMethod,
                    $transfer->amount, $transfer->currency, '1', $now,
                    'internal_transfer_dispatch', $reversal->getKey(),
                    $reversal->transfer_number, $actor, $transfer->branch_id,
                );
            }

            // The opposite movements, and the originals marked
            // reversed with the link — never edited or deleted.
            $reversalMovements = [];

            $reversalMovements[] = app(RecordCashMovementAction::class)(
                $business, $to, CashAccountMovement::DIRECTION_OUT,
                $transfer->amount, $transfer->currency, 'internal_transfer_out',
                'internal_transfer', $reversal->getKey(), $reversal->transfer_number,
                ['counterparty_id' => $from->getKey(), 'counterparty_type' => 'cash_account'],
                $actor,
            );

            $reversalMovements[] = app(RecordCashMovementAction::class)(
                $business, $from, CashAccountMovement::DIRECTION_IN,
                $transfer->amount, $transfer->currency, 'internal_transfer_in',
                'internal_transfer', $reversal->getKey(), $reversal->transfer_number,
                ['counterparty_id' => $to->getKey(), 'counterparty_type' => 'cash_account'],
                $actor,
            );

            // The original legs, in posting order: the dispatch
            // outflow first, then the destination inflow (the fee
            // movement is excluded — it is not reversed).
            $originals = CashAccountMovement::query()
                ->where('source_type', 'internal_transfer')
                ->where('source_id', (string) $transfer->getKey())
                ->whereIn('movement_type', ['internal_transfer_out', 'internal_transfer_in'])
                ->where('posting_status', CashAccountMovement::STATUS_POSTED)
                ->orderBy('id')
                ->get();

            // Pair by account, not by order: the reversal of the
            // original outflow (money left the source) is the
            // reversal's inflow on the SAME account.
            foreach ($originals as $original) {
                $pair = collect($reversalMovements)->firstWhere('cash_account_id', $original->cash_account_id);

                $original->update([
                    'posting_status' => CashAccountMovement::STATUS_REVERSED,
                    'reversal_id' => $pair?->getKey(),
                ]);
            }

            $transfer->update([
                'status' => InternalTransfer::STATUS_REVERSED,
                'reversed_by_id' => $reversal->getKey(),
                'reversal_reason' => $reason,
            ]);

            return $reversal;
        });
    }
}
