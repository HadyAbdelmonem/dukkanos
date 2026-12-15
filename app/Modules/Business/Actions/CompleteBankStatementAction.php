<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\BankStatement;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * Completes a DRAFT statement (F11.4, D8/D11): refused while any
 * line is unmatched, and refused while opening + Σ lines ≠ the
 * stated closing (a manually added line changes the sum — the
 * user corrects the stated closing or removes the wrong line).
 * A completed statement is read-only; there is no reopen.
 */
final class CompleteBankStatementAction extends Action
{
    protected function handle(mixed ...$args): BankStatement
    {
        /** @var Business $business */
        /** @var BankStatement $statement */
        /** @var User $actor */
        [$business, $statement, $actor] = $args;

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

        if ($statement->unmatchedItems()->exists()) {
            throw ValidationException::withMessages([
                'status' => trans('bank_statements.unmatched_lines_remain'),
            ]);
        }

        $sum = BigDecimal::zero();
        foreach ($statement->items()->pluck('amount') as $amount) {
            $sum = $sum->plus(BigDecimal::of((string) $amount));
        }

        $computed = BigDecimal::of($statement->opening_balance)->plus($sum);

        if ($computed->compareTo(BigDecimal::of($statement->closing_balance)) !== 0) {
            throw ValidationException::withMessages([
                'closing_balance' => trans('bank_statements.closing_mismatch', [
                    'computed' => $computed->toScale(4)->__toString(),
                ]),
            ]);
        }

        $statement->update(['status' => BankStatement::STATUS_COMPLETED]);

        return $statement->refresh();
    }
}
