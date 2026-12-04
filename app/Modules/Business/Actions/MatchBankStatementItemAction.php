<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\BankStatement;
use App\Modules\Business\Models\BankStatementItem;
use App\Modules\Business\Models\BankStatementMatch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Identity\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Matches ONE statement line to ONE ledger movement, manually
 * (F11.4, D3/D4): the user picks the movement; the match is
 * refused unless the movement is posted, belongs to the same
 * business and the same cash account, and its signed amount
 * equals the line amount EXACTLY. A bank fee (98 against a 100
 * movement) cannot be matched — the remedy is recording the fee
 * as its own movement first, then matching.
 */
final class MatchBankStatementItemAction extends Action
{
    protected function handle(mixed ...$args): BankStatementMatch
    {
        /** @var Business $business */
        /** @var BankStatementItem $item */
        /** @var User $actor */
        [$business, $item, $movementId, $actor] = $args;

        $statement = $item->statement;

        if ((int) $statement->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'statement' => trans('bank_statements.statement_foreign'),
            ]);
        }

        if ($statement->status !== BankStatement::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => trans('bank_statements.statement_not_draft'),
            ]);
        }

        if ($item->match !== null) {
            throw ValidationException::withMessages([
                'item' => trans('bank_statements.item_already_matched'),
            ]);
        }

        $movement = CashAccountMovement::query()->where('id', $movementId)->firstOrFail();

        if ((int) $movement->business_id !== (int) $business->getKey()
            || (int) $movement->cash_account_id !== (int) $statement->cash_account_id) {
            throw ValidationException::withMessages([
                'movement_id' => trans('bank_statements.movement_foreign'),
            ]);
        }

        if ($movement->posting_status !== CashAccountMovement::STATUS_POSTED) {
            throw ValidationException::withMessages([
                'movement_id' => trans('bank_statements.movement_not_posted'),
            ]);
        }

        if (BankStatementMatch::query()->where('cash_account_movement_id', $movement->getKey())->exists()) {
            throw ValidationException::withMessages([
                'movement_id' => trans('bank_statements.movement_already_matched'),
            ]);
        }

        if (BigDecimal::of($movement->signed_amount)->compareTo(BigDecimal::of($item->amount)) !== 0) {
            throw ValidationException::withMessages([
                'movement_id' => trans('bank_statements.amount_mismatch', [
                    'line' => BigDecimal::of($item->amount)->toScale(4)->__toString(),
                    'movement' => BigDecimal::of($movement->signed_amount)->toScale(4)->__toString(),
                ]),
            ]);
        }

        return BankStatementMatch::query()->create([
            'bank_statement_item_id' => $item->getKey(),
            'cash_account_movement_id' => $movement->getKey(),
            'matched_by' => $actor->getKey(),
            'matched_at' => CarbonImmutable::now(),
        ]);
    }
}
