<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockTransfer;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a stock transfer (F6.5): allowed
 * only before dispatch (draft/pending/
 * approved) — no movements exist yet, so
 * nothing is reversed.
 */
final class CancelStockTransferAction extends Action
{
    protected function handle(mixed ...$args): StockTransfer
    {
        /** @var StockTransfer $transfer */
        /** @var User $actor */
        [$transfer, $actor] = $args;

        if (! in_array($transfer->status, [
            StockTransfer::STATUS_DRAFT,
            StockTransfer::STATUS_PENDING_APPROVAL,
            StockTransfer::STATUS_APPROVED,
        ], true)) {
            throw ValidationException::withMessages([
                'status' => trans('stock.transfer_not_cancellable'),
            ]);
        }

        $transfer->update(['status' => StockTransfer::STATUS_CANCELLED]);

        return $transfer->fresh();
    }
}
