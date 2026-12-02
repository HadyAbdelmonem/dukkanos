<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashReconciliation;
use App\Modules\Business\Models\ReconciliationMatch;
use App\Modules\Identity\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Matches one ledger movement to a
 * statement line, manually (F5.9, E5.17):
 * the user supplies the statement
 * reference, and the match is recorded
 * with who matched it and when. There is
 * NO auto-match code path anywhere —
 * amount alone never confirms a match.
 */
final class MatchReconciliationMovementAction extends Action
{
    protected function handle(mixed ...$args): ReconciliationMatch
    {
        /** @var Business $business */
        /** @var CashReconciliation $reconciliation */
        /** @var User $actor */
        [$business, $reconciliation, $movementId, $statementReference, $actor] = $args;

        if ((int) $reconciliation->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'reconciliation' => trans('statements.reconciliation_foreign'),
            ]);
        }

        if ($reconciliation->status !== CashReconciliation::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => trans('statements.reconciliation_not_draft'),
            ]);
        }

        $movement = CashAccountMovement::query()->where('id', $movementId)->firstOrFail();

        if ((int) $movement->business_id !== (int) $business->getKey()
            || (int) $movement->cash_account_id !== (int) $reconciliation->cash_account_id) {
            throw ValidationException::withMessages([
                'movement_id' => trans('statements.movement_foreign'),
            ]);
        }

        return ReconciliationMatch::updateOrCreate(
            [
                'cash_reconciliation_id' => $reconciliation->getKey(),
                'cash_account_movement_id' => $movement->getKey(),
            ],
            [
                'statement_reference' => $statementReference,
                'matched_by' => $actor->getKey(),
            ],
        );
    }
}
