<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Accounting\Support\PostingMatrix;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\OwnerTransaction;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Services\PaymentPostingService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records an owner transaction (F9.4, E9.7) — other income, an
 * owner drawing, or a capital injection. The record IS the
 * posting: the cash movement + the journal land in the same
 * transaction as the row, so a document never exists without
 * its posting and the three kinds can never be misclassified
 * as a sale, an expense, or an internal transfer.
 *
 * Journals (all at the occurred date, base currency):
 * - other income: Dr the cash account's GL / Cr the SELECTED
 *   income account (explicit legs — the credit account is
 *   user-selected, so no matrix row can express it).
 * - owner drawing: Dr owner_drawings 3200 / Cr the method
 *   (matrix row `owner_drawing`).
 * - capital injection: Dr the method / Cr owner_capital 3100
 *   (matrix row `capital_injection`).
 *
 * @param array{
 *   kind: string,
 *   cash_account_id: int,
 *   gl_account_id?: int|null,
 *   branch_id?: int|null,
 *   amount: string,
 *   occurred_at: string,
 *   notes?: string|null
 * } $data
 */
final class RecordOwnerTransactionAction extends Action
{
    /** Matrix methods an owner transaction may use (the F9.3 expense-payment set). */
    public const PAYABLE_METHODS = ['cash', 'bank', 'instapay', 'wallet'];

    /** Income-account codes that may never receive other income. */
    public const FORBIDDEN_INCOME_CODES = ['4000', '4100', '4200', '4300', '4400'];

    protected function handle(mixed ...$args): OwnerTransaction
    {
        /** @var Business $business */
        /** @var array{kind: string, cash_account_id: int, gl_account_id?: int|null, branch_id?: int|null, amount: string, occurred_at: string, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();
        $kind = (string) $data['kind'];

        if (! in_array($kind, OwnerTransaction::KINDS, true)) {
            throw ValidationException::withMessages([
                'kind' => trans('owner_transactions.kind_invalid'),
            ]);
        }

        $account = CashAccount::query()
            ->where('business_id', $businessId)
            ->where('id', (int) $data['cash_account_id'])
            ->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('owner_transactions.cash_account_foreign'),
            ]);
        }

        if ($account->status !== CashAccount::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('owner_transactions.cash_account_not_active'),
            ]);
        }

        if ($account->currency !== $business->base_currency) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('owner_transactions.cash_account_currency'),
            ]);
        }

        $method = PaymentPostingService::methodKeyFor($account);

        if (! in_array($method, self::PAYABLE_METHODS, true)) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('owner_transactions.cash_account_method'),
            ]);
        }

        $branchId = $data['branch_id'] ?? null;

        if ($branchId !== null && ! $business->branches()->where('id', (int) $branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => trans('owner_transactions.branch_foreign'),
            ]);
        }

        $amount = BigDecimal::of((string) $data['amount']);

        if (! $amount->isPositive()) {
            throw ValidationException::withMessages([
                'amount' => trans('owner_transactions.amount_positive'),
            ]);
        }

        $occurredAt = CarbonImmutable::parse((string) $data['occurred_at'])->startOfDay();

        // Date-string comparison against the business-local day:
        // the occurred date is a calendar date, so a timezone
        // offset must never make a today record look future.
        if ($occurredAt->toDateString() > CarbonImmutable::now($business->timezone)->toDateString()) {
            throw ValidationException::withMessages([
                'occurred_at' => trans('owner_transactions.occurred_future'),
            ]);
        }

        $counterAccount = $this->resolveCounterAccount($business, $kind, $data);

        return DB::transaction(function () use ($business, $businessId, $kind, $account, $method, $branchId, $amount, $occurredAt, $counterAccount, $data, $actor): OwnerTransaction {
            $record = OwnerTransaction::create([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'cash_account_id' => $account->getKey(),
                'gl_account_id' => $counterAccount->getKey(),
                'kind' => $kind,
                'document_number' => app(DocumentNumberService::class)->next(
                    $businessId, null, 'owner_transaction_'.$kind, OwnerTransaction::NUMBER_PREFIXES[$kind],
                ),
                'occurred_at' => $occurredAt->toDateString(),
                'amount' => (string) $amount->toScale(4),
                'currency' => $business->base_currency,
                'status' => OwnerTransaction::STATUS_POSTED,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->getKey(),
            ]);

            $direction = $record->direction();
            $movementType = OwnerTransaction::MOVEMENT_TYPE_FOR_KIND[$kind];

            $movement = app(RecordCashMovementAction::class)(
                $business, $account, $direction,
                (string) $amount->toScale(4), $account->currency, $movementType,
                'owner_transaction', $record->getKey(), $record->document_number,
                [
                    'transaction_at' => $occurredAt,
                    'notes' => $data['notes'] ?? null,
                ], $actor,
            );

            $journal = $this->postJournal(
                $business, $record, $account, $method, $counterAccount, $amount, $occurredAt, $actor,
            );

            $record->update(['journal_entry_id' => $journal->getKey()]);

            AuditLogger::record('owner_transactions.created', $record->fresh(), [
                'document_number' => $record->document_number,
                'kind' => $kind,
                'amount' => (string) $amount->toScale(4),
                'cash_account_id' => $account->getKey(),
                'counter_account_code' => $counterAccount->code,
                'movement_number' => $movement->movement_number,
            ], $actor, $businessId);

            return $record->fresh();
        });
    }

    /**
     * The counter-account: the user-selected income account for
     * other income (revenue + credit-normal, never the control
     * or the sales accounts — the E9.7 guard), or the fixed
     * role account for a drawing (3200) / capital (3100).
     *
     * @param  array{gl_account_id?: int|null}  $data
     */
    private function resolveCounterAccount(Business $business, string $kind, array $data): ChartOfAccount
    {
        if ($kind === OwnerTransaction::KIND_OTHER_INCOME) {
            $selectedId = $data['gl_account_id'] ?? null;

            if ($selectedId === null) {
                throw ValidationException::withMessages([
                    'gl_account_id' => trans('owner_transactions.income_account_required'),
                ]);
            }

            $selected = ChartOfAccount::query()
                ->where('business_id', (int) $business->getKey())
                ->where('id', (int) $selectedId)
                ->first();

            if ($selected === null
                || $selected->account_type !== ChartOfAccount::TYPE_REVENUE
                || $selected->normal_balance !== ChartOfAccount::NORMAL_CREDIT
                || in_array($selected->code, self::FORBIDDEN_INCOME_CODES, true)
                || ! $selected->is_active
            ) {
                throw ValidationException::withMessages([
                    'gl_account_id' => trans('owner_transactions.income_account_invalid'),
                ]);
            }

            return $selected;
        }

        $role = $kind === OwnerTransaction::KIND_OWNER_DRAWING ? 'owner_drawings' : 'owner_capital';

        $resolved = AccountMappingResolver::accountFor($business, $role);

        if ($resolved === null) {
            throw ValidationException::withMessages([
                'kind' => trans('accounting.opening_unmapped_role', ['role' => $role]),
            ]);
        }

        return $resolved;
    }

    /**
     * The journal. Drawing and capital go through the matrix
     * (one fixed role + the method); other income posts with
     * explicit legs because its credit account is selected.
     */
    private function postJournal(Business $business, OwnerTransaction $record, CashAccount $account, string $method, ChartOfAccount $counterAccount, BigDecimal $amount, CarbonImmutable $at, User $actor): JournalEntry
    {
        $scaled = (string) $amount->toScale(4);

        if ($record->isOwnerDrawing()) {
            return app(MatrixPostingService::class)->post(
                $business, 'owner_drawing', $method, null,
                $scaled, $account->currency, '1', $at,
                'owner_transaction', (int) $record->getKey(),
                $record->document_number, $actor, $record->branch_id,
            );
        }

        if ($record->isCapitalInjection()) {
            return app(MatrixPostingService::class)->post(
                $business, 'capital_injection', $method, null,
                $scaled, $account->currency, '1', $at,
                'owner_transaction', (int) $record->getKey(),
                $record->document_number, $actor, $record->branch_id,
            );
        }

        $methodRole = PostingMatrix::roleForMethod($method);
        $methodAccount = $methodRole !== null
            ? AccountMappingResolver::accountFor($business, $methodRole)
            : null;

        if ($methodAccount === null) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('accounting.opening_unmapped_role', ['role' => (string) $methodRole]),
            ]);
        }

        return app(PostingService::class)->post(
            $business,
            'owner_transaction',
            (int) $record->getKey(),
            $record->document_number,
            $record->currency,
            '1',
            $at,
            [
                ['gl_account_id' => (int) $methodAccount->getKey(), 'debit' => $scaled, 'credit' => '0'],
                ['gl_account_id' => (int) $counterAccount->getKey(), 'debit' => '0', 'credit' => $scaled],
            ],
            $record->branch_id,
            $actor,
        );
    }
}
