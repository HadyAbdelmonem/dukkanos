<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Sequences\DocumentNumberService;

/**
 * Creates a manual journal (F4.5): the document
 * number comes from the F1.5 sequence
 * (`JV-0001`…), and the sequence number is also
 * the engine's `source_id`, so re-submitting
 * the same manual journal is idempotent by
 * construction. The balance and period checks
 * live in the engine.
 */
final class CreateManualJournalAction extends Action
{
    protected function handle(mixed ...$args): JournalEntry
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $at, $currency, $exchangeRate, $branchId, $lines, $actor] = $args;
        $description = $args[7] ?? null;

        [$number] = app(DocumentNumberService::class)->nextRaw(
            (int) $business->getKey(), null, 'manual_journal', 'JV-', 4,
        );

        $documentNumber = 'JV-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);

        return app(PostingService::class)->post(
            $business,
            'manual_journal',
            $number,
            $documentNumber,
            $currency,
            $exchangeRate,
            $at,
            $lines,
            $branchId,
            $actor,
            is_string($description) ? $description : null,
        );
    }
}
