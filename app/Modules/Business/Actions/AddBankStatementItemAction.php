<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\BankStatement;
use App\Modules\Business\Models\BankStatementItem;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Adds ONE line by hand to a DRAFT statement (F11.4, D2) — the
 * manual path for banks whose export is a PDF or a photo. Same
 * per-line validation as an imported line. The stated closing is
 * NOT re-checked here: completion refuses while opening + Σ lines
 * ≠ closing, and the user corrects the stated figure there.
 */
final class AddBankStatementItemAction extends Action
{
    protected function handle(mixed ...$args): BankStatementItem
    {
        /** @var Business $business */
        /** @var BankStatement $statement */
        /** @var array{occurred_on: string, reference: string|null, description: string|null, amount: string} $data */
        /** @var User $actor */
        [$business, $statement, $data, $actor] = $args;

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

        $occurredOn = CarbonImmutable::parse($data['occurred_on'])->startOfDay();

        if ($occurredOn->isFuture()) {
            throw ValidationException::withMessages([
                'occurred_on' => trans('bank_statements.future_date'),
            ]);
        }

        if (! is_numeric($data['amount'])) {
            throw ValidationException::withMessages([
                'amount' => trans('bank_statements.bad_amount'),
            ]);
        }

        return $statement->items()->create([
            'occurred_on' => $occurredOn->toDateString(),
            'reference' => $data['reference'],
            'description' => $data['description'],
            'amount' => BigDecimal::of($data['amount'])->toScale(4)->__toString(),
        ]);
    }
}
