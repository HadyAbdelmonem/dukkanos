<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Support\AccountingPeriodResolver;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\DayCloseService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The journal engine (F4.4). Every financial
 * movement posts through here: one balanced
 * entry, validated, in one transaction, and
 * idempotent per source document.
 *
 * Lines are `['gl_account_id' => int, 'debit'
 * => string, 'credit' => string, 'party_id' =>
 * ?int, 'party_type' => ?string]` — exactly one
 * side greater than zero per line. Base amounts
 * are amount × exchange rate, half-up to 4
 * decimals; if the rounded base sums differ,
 * the posting is refused (the caller fixes the
 * allocation — the engine never silently
 * adjusts a line).
 */
final class PostingService
{
    /**
     * @param  array<int, array{gl_account_id: int, debit: string, credit: string, party_id?: int|null, party_type?: string|null, description?: string|null}>  $lines
     */
    public function post(
        Business $business,
        string $sourceType,
        int $sourceId,
        string $documentNumber,
        string $currency,
        string $exchangeRate,
        CarbonImmutable $at,
        array $lines,
        ?int $branchId,
        User $actor,
        ?string $description = null,
    ): JournalEntry {
        // The day-lock guard (F9.8, D6): a journal dated on a locked
        // day needs day_close.post_backdated. It runs before this
        // method's own transaction, so the override audit survives;
        // a refusal throws a 422 (its audit attempt rolls back with
        // the refused posting — the codebase's refusal rule).
        app(DayCloseService::class)->assertNotLockedOrAllowed($business, $at, $actor);

        $payloadHash = $this->payloadHash(
            $sourceType, $sourceId, $documentNumber, $currency,
            $exchangeRate, $at, $branchId, $lines,
        );

        try {
            return DB::transaction(function () use (
                $business, $sourceType, $sourceId, $documentNumber,
                $currency, $exchangeRate, $at, $lines, $branchId,
                $actor, $payloadHash, $description,
            ): JournalEntry {
                $existing = $this->findBySource($business, $sourceType, $sourceId);

                if ($existing !== null) {
                    return $this->resolveExisting($existing, $payloadHash);
                }

                return $this->create(
                    $business, $sourceType, $sourceId, $documentNumber,
                    $currency, $exchangeRate, $at, $lines, $branchId,
                    $actor, $payloadHash, $description,
                );
            });
        } catch (QueryException $e) {
            // Two workers raced on the same source:
            // the unique index let one insert win.
            // Re-read and apply the same hash rule.
            if (! str_contains($e->getMessage(), 'journal_entries_source_unique') && $e->getCode() !== '23000') {
                throw $e;
            }

            $existing = $this->findBySource($business, $sourceType, $sourceId);

            if ($existing === null) {
                throw $e;
            }

            return $this->resolveExisting($existing, $payloadHash);
        }
    }

    private function resolveExisting(JournalEntry $existing, string $payloadHash): JournalEntry
    {
        if ($existing->payload_hash === $payloadHash) {
            // A retry of the same posting returns the
            // original entry — nothing is created twice.
            return $existing;
        }

        throw ValidationException::withMessages([
            'source' => trans('accounting.journal_source_conflict'),
        ]);
    }

    /**
     * @param  array<int, array{gl_account_id: int, debit: string, credit: string, party_id?: int|null, party_type?: string|null, description?: string|null}>  $lines
     */
    private function create(
        Business $business,
        string $sourceType,
        int $sourceId,
        string $documentNumber,
        string $currency,
        string $exchangeRate,
        CarbonImmutable $at,
        array $lines,
        ?int $branchId,
        User $actor,
        string $payloadHash,
        ?string $description = null,
    ): JournalEntry {
        $businessId = $business->getKey();

        if (count($lines) < 2) {
            throw ValidationException::withMessages([
                'lines' => trans('accounting.journal_min_lines'),
            ]);
        }

        if (strlen($currency) !== 3) {
            throw ValidationException::withMessages([
                'currency' => trans('accounting.journal_invalid_currency'),
            ]);
        }

        $rate = BigDecimal::of($exchangeRate);

        if ($rate->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'exchange_rate' => trans('accounting.journal_invalid_rate'),
            ]);
        }

        // The period is decided by the local date in
        // the business timezone (F4.3 resolver).
        $period = AccountingPeriodResolver::periodFor($business, $at);

        if ($period === null) {
            throw ValidationException::withMessages([
                'period' => trans('accounting.journal_no_period'),
            ]);
        }

        if (! $period->isOpen()) {
            throw ValidationException::withMessages([
                'period' => trans('accounting.journal_closed_period'),
            ]);
        }

        if ($branchId !== null) {
            $branch = Branch::query()
                ->where('business_id', $businessId)
                ->find($branchId);

            if ($branch === null) {
                throw ValidationException::withMessages([
                    'branch_id' => trans('accounting.journal_invalid_branch'),
                ]);
            }
        }

        // Accounts: every line's account must exist,
        // belong to this business, and be active.
        $accountIds = array_values(array_unique(array_map(
            fn (array $line): int => (int) $line['gl_account_id'],
            $lines,
        )));

        $accounts = ChartOfAccount::query()
            ->where('business_id', $businessId)
            ->whereIn('id', $accountIds)
            ->get(['id', 'is_active']);

        if ($accounts->count() !== count($accountIds)
            || $accounts->contains(fn (ChartOfAccount $account): bool => ! $account->is_active)) {
            throw ValidationException::withMessages([
                'lines' => trans('accounting.journal_invalid_account'),
            ]);
        }

        // A zero-value entry — every line carrying neither side — is
        // legitimate: the inventory actions post one when a movement has no
        // value because the item has no cost yet. The movement still lands and
        // the entry balances at zero. Any other entry must give every line
        // exactly one side.
        $zeroValueEntry = true;

        foreach ($lines as $line) {
            if (! BigDecimal::of($line['debit'])->isZero() || ! BigDecimal::of($line['credit'])->isZero()) {
                $zeroValueEntry = false;
                break;
            }
        }

        // One side per line, and the base sums must
        // balance exactly after half-up rounding.
        $baseDebitTotal = BigDecimal::zero();
        $baseCreditTotal = BigDecimal::zero();
        $prepared = [];

        foreach ($lines as $line) {
            $debit = BigDecimal::of($line['debit']);
            $credit = BigDecimal::of($line['credit']);

            if ($debit->isNegative() || $credit->isNegative()) {
                throw ValidationException::withMessages([
                    'lines' => trans('accounting.journal_negative_amount'),
                ]);
            }

            $debitSet = $debit->isPositive();
            $creditSet = $credit->isPositive();

            if ($debitSet === $creditSet && ! ($zeroValueEntry && ! $debitSet)) {
                throw ValidationException::withMessages([
                    'lines' => trans('accounting.journal_invalid_side'),
                ]);
            }

            if (($line['party_id'] ?? null) === null xor ($line['party_type'] ?? null) === null) {
                throw ValidationException::withMessages([
                    'lines' => trans('accounting.journal_invalid_party'),
                ]);
            }

            $baseDebit = $debit->multipliedBy($rate)->toScale(4, RoundingMode::HalfUp);
            $baseCredit = $credit->multipliedBy($rate)->toScale(4, RoundingMode::HalfUp);

            $baseDebitTotal = $baseDebitTotal->plus($baseDebit);
            $baseCreditTotal = $baseCreditTotal->plus($baseCredit);

            $prepared[] = [
                'gl_account_id' => (int) $line['gl_account_id'],
                'party_id' => $line['party_id'] ?? null,
                'party_type' => $line['party_type'] ?? null,
                'debit' => (string) $debit->toScale(4, RoundingMode::HalfUp),
                'credit' => (string) $credit->toScale(4, RoundingMode::HalfUp),
                'currency' => $currency,
                'base_debit' => (string) $baseDebit,
                'base_credit' => (string) $baseCredit,
                'description' => $line['description'] ?? null,
            ];
        }

        if (! $baseDebitTotal->isEqualTo($baseCreditTotal)) {
            throw ValidationException::withMessages([
                'lines' => trans('accounting.journal_unbalanced'),
            ]);
        }

        $entry = JournalEntry::create([
            'business_id' => $businessId,
            'branch_id' => $branchId,
            'period_id' => $period->getKey(),
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'document_number' => $documentNumber,
            'currency' => $currency,
            'exchange_rate' => (string) $rate->toScale(8, RoundingMode::HalfUp),
            'status' => JournalEntry::STATUS_POSTED,
            'description' => $description,
            'created_by' => $actor->getKey(),
            'payload_hash' => $payloadHash,
        ]);

        foreach ($prepared as $line) {
            $entry->lines()->create($line);
        }

        AuditLogger::record('accounting.journal_posted', $entry, [
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'document_number' => $documentNumber,
            'base_total' => (string) $baseDebitTotal,
        ], $actor, $businessId);

        return $entry->refresh();
    }

    private function findBySource(Business $business, string $sourceType, int $sourceId): ?JournalEntry
    {
        return JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->first();
    }

    /**
     * @param  array<int, array{gl_account_id: int, debit: string, credit: string, party_id?: int|null, party_type?: string|null}>  $lines
     */
    private function payloadHash(
        string $sourceType,
        int $sourceId,
        string $documentNumber,
        string $currency,
        string $exchangeRate,
        CarbonImmutable $at,
        ?int $branchId,
        array $lines,
    ): string {
        // The document number is NOT part of the hash:
        // it is a system-assigned label, and a retry
        // allocates a fresh one (OB-0002 after
        // OB-0001). Two identical postings of the
        // same source must hash the same, or
        // idempotency would break for fixed sources
        // like the opening balances (F4.6).
        $canonical = [
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'currency' => $currency,
            'exchange_rate' => $exchangeRate,
            'date' => $at->toDateString(),
            'branch_id' => $branchId,
            'lines' => array_map(fn (array $line): array => [
                'gl_account_id' => (int) $line['gl_account_id'],
                'debit' => $line['debit'],
                'credit' => $line['credit'],
                'party_id' => $line['party_id'] ?? null,
                'party_type' => $line['party_type'] ?? null,
            ], $lines),
        ];

        return hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
    }
}
