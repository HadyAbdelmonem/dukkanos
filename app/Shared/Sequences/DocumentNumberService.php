<?php

declare(strict_types=1);

namespace App\Shared\Sequences;

use App\Models\DocumentSequence;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Concurrency-safe document numbering (F1.5, E1.4).
 *
 * `next()` locks the sequence row (`SELECT … FOR UPDATE`) and increments
 * it inside a transaction. The increment therefore participates in the
 * caller's transaction: if the document's transaction rolls back, the
 * number is released and issued again — a rollback never permanently
 * consumes a number. When called standalone, the service wraps the work
 * in its own transaction.
 *
 * The first allocation for a (business, branch, type) creates the sequence
 * row atomically inside the same transaction; a concurrent first-use race
 * (two transactions creating the same row) is resolved by retrying the
 * locked read after the unique-constraint violation.
 *
 * Numbers are unique and correctly sequenced per (business, type) —
 * DISTINCT across branch scopes (fix-v2 item 11). A branch-scoped row
 * used to start at 1 while e.g. PI-0001 already existed under another
 * scope, and purchase documents / payments carry a business-wide
 * unique index on the number, so the second branch's first document
 * collided. Allocation therefore locks every scope row for the
 * (business, type), issues the highest `next_number` among them, and
 * advances all rows together, so no two scopes can ever issue the
 * same number (a one-off seed offset would still collide on the
 * following allocation in the older scope).
 * Gaps can only come from a committed allocation whose document was later
 * cancelled-by-reversal — which is a business event, not a numbering loss.
 */
final class DocumentNumberService
{
    private const MAX_CREATE_RETRIES = 3;

    /**
     * Issue the next document number, e.g. `INV-0001`.
     *
     * @param  int  $businessId  The tenant (business) the document belongs to.
     * @param  int|null  $branchId  Null = business-level sequence.
     * @param  string  $documentType  E.g. `sales_invoice`, `purchase_order`.
     * @param  string|null  $prefix  Used only when the sequence row is
     *                               created; afterwards the stored prefix wins.
     * @param  int  $padding  Zero-padding width, used only at creation.
     */
    public function next(
        int $businessId,
        ?int $branchId,
        string $documentType,
        ?string $prefix = null,
        int $padding = 4,
    ): string {
        [$number, $sequencePrefix, $sequencePadding] = $this->nextRaw(
            $businessId, $branchId, $documentType, $prefix, $padding,
        );

        return ($sequencePrefix ?? '').str_pad((string) $number, $sequencePadding, '0', STR_PAD_LEFT);
    }

    /**
     * Issue the next raw sequence number (F4.5):
     * the integer behind `next()`. Callers that
     * need the number itself — a manual journal
     * uses it as its idempotency `source_id` —
     * take it here instead of parsing the
     * formatted string.
     *
     * @return array{0: int, 1: string|null, 2: int}
     */
    public function nextRaw(
        int $businessId,
        ?int $branchId,
        string $documentType,
        ?string $prefix = null,
        int $padding = 4,
    ): array {
        if ($businessId <= 0) {
            throw new InvalidArgumentException('businessId must be a positive integer.');
        }

        if ($branchId !== null && $branchId <= 0) {
            throw new InvalidArgumentException('branchId must be a positive integer or null.');
        }

        if ($documentType === '') {
            throw new InvalidArgumentException('documentType must not be empty.');
        }

        if ($padding < 1 || $padding > 12) {
            throw new InvalidArgumentException('padding must be between 1 and 12.');
        }

        return DB::transaction(function () use ($businessId, $branchId, $documentType, $prefix, $padding) {
            [$sequence, $number] = $this->lockOrCreate($businessId, $branchId, $documentType, $prefix, $padding);

            // Advance EVERY branch scope together (fix-v2 item 11):
            // the issued number is then distinct business-wide, and
            // the next allocation in any scope continues after it.
            // The UPDATE runs inside the (caller's) transaction, so a
            // rollback releases this number — see the class docblock.
            DocumentSequence::query()
                ->where('business_id', $businessId)
                ->where('document_type', $documentType)
                ->update(['next_number' => $number + 1]);

            return [$number, $sequence->prefix, $sequence->padding];
        });
    }

    /**
     * Lock every scope row for the (business, type), creating the
     * requested scope's row when missing, and return it with the
     * number to issue: the highest `next_number` across scopes.
     *
     * @return array{0: DocumentSequence, 1: int}
     */
    private function lockOrCreate(
        int $businessId,
        ?int $branchId,
        string $documentType,
        ?string $prefix,
        int $padding,
    ): array {
        $attempts = 0;

        while (true) {
            $sequences = DocumentSequence::query()
                ->where('business_id', $businessId)
                ->where('document_type', $documentType)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $number = (int) ($sequences->max('next_number') ?? 1);

            $sequence = $sequences->first(
                fn (DocumentSequence $row): bool => $row->branch_id === $branchId,
            );

            if ($sequence !== null) {
                return [$sequence, $number];
            }

            try {
                $sequence = DocumentSequence::create([
                    'business_id' => $businessId,
                    'branch_id' => $branchId,
                    'document_type' => $documentType,
                    'prefix' => $prefix,
                    'next_number' => $number,
                    'padding' => $padding,
                ]);

                return [$sequence, $number];
            } catch (QueryException $e) {
                // Another transaction created the row first (unique
                // constraint on business/branch/type). Re-read it locked.
                if (! $this->isDuplicateKey($e) || ++$attempts >= self::MAX_CREATE_RETRIES) {
                    throw $e;
                }
            }
        }
    }

    private function isDuplicateKey(QueryException $e): bool
    {
        // SQLSTATE 23000 covers MySQL (1062) and sqlite (2067) duplicates.
        return $e->getCode() === '23000'
            || str_contains($e->getMessage(), 'Duplicate entry')
            || str_contains($e->getMessage(), 'UNIQUE constraint failed');
    }
}
