<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\OwnerTransaction;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reverses an owner transaction (F9.4). A posted record cannot
 * be edited — the correction path is a compensating document:
 * reverse posts the original journal's exact reversal (every
 * leg flipped, same accounts, same amounts) at now() in the
 * current open period, reverses the cash movement, and keeps
 * the row with status `reversed`. Both journals stay in the
 * ledger and net to zero, so the audit trail shows what
 * happened and why.
 */
final class ReverseOwnerTransactionAction extends Action
{
    protected function handle(mixed ...$args): OwnerTransaction
    {
        /** @var Business $business */
        /** @var OwnerTransaction $record */
        /** @var string|null $reason */
        /** @var User $actor */
        [$business, $record, $reason, $actor] = $args;

        if ((int) $record->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'owner_transaction' => trans('owner_transactions.record_foreign'),
            ]);
        }

        if ($record->isReversed()) {
            throw ValidationException::withMessages([
                'status' => trans('owner_transactions.already_reversed'),
            ]);
        }

        if ($reason === null || trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => trans('owner_transactions.reverse_reason_required'),
            ]);
        }

        $journal = $record->journal;

        if ($journal === null) {
            throw ValidationException::withMessages([
                'status' => trans('owner_transactions.journal_missing'),
            ]);
        }

        return DB::transaction(function () use ($business, $record, $reason, $actor, $journal): OwnerTransaction {
            $now = CarbonImmutable::now();

            $journal->loadMissing('lines');

            $flipped = $journal->lines->map(fn ($line) => [
                'gl_account_id' => (int) $line->gl_account_id,
                'debit' => (string) $line->credit,
                'credit' => (string) $line->debit,
            ])->all();

            $reversalJournal = app(PostingService::class)->post(
                $business,
                'owner_transaction_reverse',
                (int) $record->getKey(),
                $record->document_number,
                $record->currency,
                '1',
                $now,
                $flipped,
                $record->branch_id,
                $actor,
            );

            $movement = CashAccountMovement::query()
                ->where('business_id', (int) $business->getKey())
                ->where('source_type', 'owner_transaction')
                ->where('source_id', (string) $record->getKey())
                ->where('posting_status', CashAccountMovement::STATUS_POSTED)
                ->first();

            if ($movement !== null) {
                // The ledger half (the F5.6 reversal shape): the
                // reversal writes its own compensating movement
                // (opposite direction, same type), and the
                // original is marked reversed with the link —
                // never edited or deleted.
                $account = CashAccount::query()->where('id', (int) $movement->cash_account_id)->first();

                if ($account === null) {
                    throw ValidationException::withMessages([
                        'status' => trans('owner_transactions.cash_account_missing'),
                    ]);
                }

                $compensating = app(RecordCashMovementAction::class)(
                    $business, $account,
                    $movement->direction === CashAccountMovement::DIRECTION_IN
                        ? CashAccountMovement::DIRECTION_OUT
                        : CashAccountMovement::DIRECTION_IN,
                    (string) $record->amount,
                    $record->currency,
                    $movement->movement_type,
                    'owner_transaction',
                    $record->getKey(),
                    $record->document_number,
                    ['transaction_at' => $now, 'notes' => $reason],
                    $actor,
                );

                $movement->update([
                    'posting_status' => CashAccountMovement::STATUS_REVERSED,
                    'reversal_id' => $compensating->getKey(),
                ]);
            }

            $record->update([
                'status' => OwnerTransaction::STATUS_REVERSED,
                'reversed_by' => $actor->getKey(),
                'reversed_at' => $now,
                'reversal_reason' => $reason,
                'reversal_journal_entry_id' => $reversalJournal->getKey(),
            ]);

            AuditLogger::record('owner_transactions.reversed', $record->fresh(), [
                'document_number' => $record->document_number,
                'kind' => $record->kind,
                'reason' => $reason,
            ], $actor, (int) $business->getKey());

            return $record->fresh();
        });
    }
}
