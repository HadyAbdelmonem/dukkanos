<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\BankStatement;
use App\Modules\Business\Models\BankStatementItem;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Removes the match from a statement line (F11.4) — draft
 * statements only. The line becomes unmatched again and the
 * movement becomes matchable again.
 */
final class UnmatchBankStatementItemAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var BankStatementItem $item */
        /** @var User $actor */
        [$business, $item, $actor] = $args;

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

        $item->match()->delete();

        return null;
    }
}
