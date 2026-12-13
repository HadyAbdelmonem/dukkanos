<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Support\StockTransferAvailability;
use App\Shared\Concurrency\DeadlockRetry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approves a pending stock transfer (F6.5):
 * the maker-checker rule applies (the F5.8
 * pattern) — when the approval rule for
 * action `stock_transfer` has `maker_checker`
 * on, the approver must differ from the
 * creator.
 *
 * Approval does NOT post stock movements
 * (ع10): dispatch posts transfer_out (and
 * transfer_in for simple transfers), and
 * in-transit transfers complete on receive.
 * Approval only authorises that dispatch.
 */
final class ApproveStockTransferAction extends Action
{
    protected function handle(mixed ...$args): StockTransfer
    {
        /** @var StockTransfer $transfer */
        /** @var User $actor */
        [$transfer, $actor] = $args;

        // ع9: the status check, availability check (balance rows
        // locked) and status flip share one transaction, so two
        // concurrent approvals cannot both pass on the same stock
        // and the locks are held until the flip commits.
        return DeadlockRetry::run(fn () => DB::transaction(function () use ($transfer, $actor): StockTransfer {
            $transfer = StockTransfer::query()->whereKey($transfer->getKey())->lockForUpdate()->firstOrFail();

            if ($transfer->status !== StockTransfer::STATUS_PENDING_APPROVAL) {
                throw ValidationException::withMessages([
                    'status' => trans('stock.transfer_not_pending'),
                ]);
            }

            $rule = ApprovalRule::query()
                ->where('business_id', $transfer->business_id)
                ->where('action', ApprovalRule::ACTION_STOCK_TRANSFER)
                ->where('enabled', true)
                ->first();

            if ($rule !== null && $rule->maker_checker && (int) $transfer->created_by === (int) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'status' => trans('stock.transfer_self_approval'),
                ]);
            }

            StockTransferAvailability::assertSufficient(
                $transfer->business,
                (int) $transfer->from_warehouse_id,
                $transfer->lines->map(fn ($line) => [
                    'product_id' => (int) $line->product_id,
                    'variant_id' => $line->variant_id,
                    'quantity' => (string) $line->quantity,
                ]),
            );

            $transfer->update([
                'status' => StockTransfer::STATUS_APPROVED,
                'approved_by' => $actor->getKey(),
            ]);

            return $transfer->fresh();
        }));
    }
}
