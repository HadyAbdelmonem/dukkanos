<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reverses a posted journal (F4.5, E4.5). The
 * original stays immutable — its lines are
 * never edited — and the reversal is a new,
 * balanced entry with the sides swapped. The
 * reversal posts into the CURRENT period (the
 * reversal date), not the original's. A second
 * reversal is blocked: no separately approved
 * correction flow exists.
 */
final class ReverseJournalEntryAction extends Action
{
    protected function handle(mixed ...$args): JournalEntry
    {
        /** @var JournalEntry $original */
        /** @var User $actor */
        [$original, $at, $actor] = $args;

        if (! $original->isPosted()) {
            throw ValidationException::withMessages([
                'status' => trans('accounting.journal_already_reversed'),
            ]);
        }

        $business = $original->business;

        $reversedLines = $original->lines->map(fn ($line): array => [
            'gl_account_id' => $line->gl_account_id,
            'debit' => (string) $line->credit,
            'credit' => (string) $line->debit,
            'party_id' => $line->party_id,
            'party_type' => $line->party_type,
            'description' => $line->description,
        ])->all();

        return DB::transaction(function () use ($original, $business, $at, $actor, $reversedLines): JournalEntry {
            [$number] = app(DocumentNumberService::class)->nextRaw(
                (int) $business->getKey(), null, 'manual_journal', 'JV-', 4,
            );

            $reversal = app(PostingService::class)->post(
                $business,
                'journal_reversal',
                (int) $original->getKey(),
                'JV-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT),
                $original->currency,
                (string) $original->exchange_rate,
                $at,
                $reversedLines,
                $original->branch_id,
                $actor,
                $original->description,
            );

            $original->update([
                'status' => JournalEntry::STATUS_REVERSED,
                'reversed_by_id' => $reversal->getKey(),
            ]);

            AuditLogger::record('accounting.journal_reversed', $original, [
                'reversed_by_id' => $reversal->getKey(),
                'reversal_document' => $reversal->document_number,
            ], $actor, $business->getKey());

            return $reversal;
        });
    }
}
