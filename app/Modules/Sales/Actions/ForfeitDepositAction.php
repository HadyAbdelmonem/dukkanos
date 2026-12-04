<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\SalesOrderDeposit;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Forfeits the unapplied remainder of a
 * sales order deposit (F8.8, E8.12). A
 * journal only — no cash moves: Dr
 * customer advances / Cr other income
 * (matrix row `deposit_forfeit`). The
 * forfeiture account (other income, 4500)
 * is provisional pending the accountant
 * reviewer's confirmation (reviewer TBD).
 * Crediting sales was rejected: no sale
 * happened, and it would misstate sales
 * revenue in the F10 reports.
 *
 * @param  array{amount?: string|null}  $data
 */
final class ForfeitDepositAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesOrderDeposit $deposit */
        /** @var array{amount?: string|null} $data */
        /** @var User $actor */
        [$business, $deposit, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        $deposit->loadMissing(['order', 'payment']);

        if ((int) $deposit->order->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'deposit' => trans('sales.deposit_foreign'),
            ]);
        }

        $remainder = BigDecimal::of($deposit->remainderAmount());
        $unapplied = BigDecimal::of($deposit->payment->unappliedAmount());

        if (! $remainder->isPositive()) {
            throw ValidationException::withMessages([
                'deposit' => trans('sales.deposit_nothing_to_forfeit'),
            ]);
        }

        if ($remainder->compareTo($unapplied) > 0) {
            throw ValidationException::withMessages([
                'deposit' => trans('sales.deposit_remainder_mismatch'),
            ]);
        }

        $amount = ($data['amount'] ?? null) !== null
            ? BigDecimal::of((string) $data['amount'])
            : $remainder;

        if (! $amount->isPositive() || $amount->compareTo($remainder) > 0) {
            throw ValidationException::withMessages([
                'amount' => trans('sales.forfeit_amount_invalid'),
            ]);
        }

        $scaled = (string) $amount->toScale(4, RoundingMode::HalfUp);

        return DB::transaction(function () use ($business, $businessId, $deposit, $actor, $amount, $scaled): JournalEntry {
            $order = $deposit->order;

            /** @var JournalEntry $journal */
            $journal = app(MatrixPostingService::class)->postMultiLine(
                $business,
                [
                    ['role' => 'customer_advances', 'side' => 'debit', 'amount' => $scaled],
                    ['role' => 'other_income', 'side' => 'credit', 'amount' => $scaled],
                ],
                $order->currency,
                '1.000000',
                CarbonImmutable::now(),
                'sales_order_deposit',
                (int) $deposit->getKey(),
                $order->document_number,
                $actor,
                $order->branch_id,
            );

            $deposit->update([
                'forfeited_amount' => (string) BigDecimal::of($deposit->forfeited_amount)->plus($amount)->toScale(4, RoundingMode::HalfUp),
                'forfeit_journal_entry_id' => (int) $journal->getKey(),
            ]);

            $deposit->update(['status' => $deposit->refresh()->deriveStatus()]);

            AuditLogger::record('sales.order_deposit_forfeited', $order, [
                'document_number' => $order->document_number,
                'payment_number' => $deposit->payment->document_number,
                'journal_number' => $journal->document_number,
                'amount' => $scaled,
            ], $actor, $businessId);

            return $journal;
        });
    }
}
