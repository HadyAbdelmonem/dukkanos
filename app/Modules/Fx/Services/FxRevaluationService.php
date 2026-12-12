<?php

declare(strict_types=1);

namespace App\Modules\Fx\Services;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Fx\Models\FxRevaluation;
use App\Modules\Fx\Support\CurrencyConverter;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Period-end FX revaluation (F14.3, E14.4).
 *
 * Open foreign balances — payables, receivables, and foreign cash —
 * are revalued at the rate in force on the revaluation date. The
 * difference against the recorded base is unrealized gain/loss,
 * posted as one journal per currency (source_type
 * `fx_revaluation`). The run is idempotent per (business, date,
 * currency), and the reversal posts the flipped lines the day
 * after the revaluation date (source_type
 * `fx_revaluation_reversal`) — a reversal is an undo, never a
 * re-pricing.
 */
final class FxRevaluationService
{
    /** Cash-account type → matrix role (the mirror of PaymentPostingService). */
    private const CASH_ROLES = [
        CashAccount::TYPE_CASHBOX => 'cash',
        CashAccount::TYPE_BANK => 'bank',
        CashAccount::TYPE_INSTAPAY => 'instapay',
        CashAccount::TYPE_VODAFONE_CASH => 'vodafone_cash',
        CashAccount::TYPE_WALLET => 'wallet',
        CashAccount::TYPE_CARD_CLEARING => 'card_clearing',
    ];

    /**
     * Revalue every foreign currency with open balances on the
     * given date. Returns the run result: the revaluation records
     * (existing ones when the run is repeated) and any cash roles
     * skipped for want of a GL mapping.
     *
     * @return array{revaluations: list<FxRevaluation>, skipped_cash_roles: list<string>}
     */
    public function revalue(Business $business, CarbonImmutable $asOf, User $actor): array
    {
        $date = $asOf->startOfDay();
        $skippedRoles = [];

        return DB::transaction(function () use ($business, $date, $actor, &$skippedRoles): array {
            $revaluations = [];

            foreach ($this->openCurrencies($business) as $currency) {
                $existing = FxRevaluation::query()
                    ->where('business_id', $business->getKey())
                    ->whereDate('revalued_at', $date->format('Y-m-d'))
                    ->where('currency', $currency)
                    ->first();

                if ($existing !== null) {
                    $revaluations[] = $existing;

                    continue;
                }

                $rate = BigDecimal::of(app(CurrencyConverter::class)->rateFor($business, $currency, $date));

                // The record is created first so the journal posts
                // with its real id (the house pattern for
                // PostingService idempotency).
                $revaluation = FxRevaluation::create([
                    'business_id' => $business->getKey(),
                    'revalued_at' => $date->format('Y-m-d'),
                    'currency' => $currency,
                    'rate' => (string) $rate->toScale(8),
                    'status' => FxRevaluation::STATUS_POSTED,
                    'journal_entry_id' => null,
                    'created_by' => $actor->getKey(),
                ]);

                $lines = $this->revaluationLines($business, $currency, $rate, $skippedRoles);

                $journal = $lines === [] ? null : app(MatrixPostingService::class)->postMultiLine(
                    $business,
                    $lines,
                    $business->base_currency,
                    '1.0000',
                    $date,
                    'fx_revaluation',
                    (int) $revaluation->getKey(),
                    'FXR-'.$currency.'-'.$date->format('Ymd'),
                    $actor,
                    null,
                );

                if ($journal !== null) {
                    $revaluation->update(['journal_entry_id' => $journal->getKey()]);
                }

                AuditLogger::record('fx.revaluation_run', $revaluation, [
                    'currency' => $currency,
                    'rate' => (string) $rate->toScale(8),
                    'revalued_at' => $date->format('Y-m-d'),
                ], $actor, (int) $business->getKey());

                $revaluations[] = $revaluation;
            }

            return ['revaluations' => $revaluations, 'skipped_cash_roles' => array_values(array_unique($skippedRoles))];
        });
    }

    /**
     * Read-only preview of a run (Batch D): per open currency,
     * the rate in force on the date and the exact journal lines
     * revalue() would post — without creating anything. A
     * currency already revalued on that date is flagged, since
     * a re-run returns the existing record unchanged.
     *
     * @return list<array{currency: string, rate: string, already_run: bool, lines: array<int, array{role: string, side: string, amount: string}>, total_debit: string}>
     */
    public function preview(Business $business, CarbonImmutable $asOf): array
    {
        $date = $asOf->startOfDay();
        $preview = [];

        foreach ($this->openCurrencies($business) as $currency) {
            $existing = FxRevaluation::query()
                ->where('business_id', $business->getKey())
                ->whereDate('revalued_at', $date->format('Y-m-d'))
                ->where('currency', $currency)
                ->exists();

            $rate = BigDecimal::of(app(CurrencyConverter::class)->rateFor($business, $currency, $date));
            $skippedRoles = [];
            $lines = $existing ? [] : $this->revaluationLines($business, $currency, $rate, $skippedRoles);

            $totalDebit = BigDecimal::zero();
            foreach ($lines as $line) {
                if ($line['side'] === 'debit') {
                    $totalDebit = $totalDebit->plus(BigDecimal::of($line['amount']));
                }
            }

            $preview[] = [
                'currency' => $currency,
                'rate' => (string) $rate->toScale(8),
                'already_run' => $existing,
                'lines' => $lines,
                'total_debit' => (string) $totalDebit->toScale(4),
            ];
        }

        return $preview;
    }

    /**
     * Reverse a revaluation: post the flipped lines of its journal
     * (or just mark it reversed when it had no journal) and refuse
     * a second reversal.
     */
    public function reverse(Business $business, FxRevaluation $revaluation, User $actor, ?CarbonImmutable $at = null): ?JournalEntry
    {
        if ($revaluation->status === FxRevaluation::STATUS_REVERSED) {
            throw ValidationException::withMessages([
                'revaluation' => trans('fx.revaluation_already_reversed'),
            ]);
        }

        $at = ($at ?? CarbonImmutable::instance($revaluation->revalued_at)->addDay())->startOfDay();

        return DB::transaction(function () use ($business, $revaluation, $actor, $at): ?JournalEntry {
            $journal = $revaluation->journalEntry;

            $reversal = null;

            if ($journal !== null) {
                $lines = [];

                foreach ($journal->lines as $line) {
                    $lines[] = [
                        'gl_account_id' => (int) $line->gl_account_id,
                        'debit' => (string) $line->credit,
                        'credit' => (string) $line->debit,
                    ];
                }

                $reversal = app(PostingService::class)->post(
                    $business,
                    'fx_revaluation_reversal',
                    (int) $revaluation->getKey(),
                    $journal->document_number.'-R',
                    $business->base_currency,
                    '1.0000',
                    $at,
                    $lines,
                    $journal->branch_id,
                    $actor,
                );
            }

            $revaluation->update([
                'status' => FxRevaluation::STATUS_REVERSED,
                'reversal_journal_entry_id' => $reversal !== null ? $reversal->getKey() : null,
                'reversed_at' => $at->format('Y-m-d'),
            ]);

            AuditLogger::record('fx.revaluation_reversed', $revaluation, [
                'currency' => $revaluation->currency,
                'revalued_at' => $revaluation->revalued_at->format('Y-m-d'),
            ], $actor, (int) $business->getKey());

            return $reversal;
        });
    }

    /**
     * Foreign currencies with an open balance: open posted invoices
     * (payables/receivables) or a non-zero foreign cash balance.
     *
     * @return list<string>
     */
    private function openCurrencies(Business $business): array
    {
        $currencies = [];

        foreach (['purchase_invoice', 'sales_invoice'] as $type) {
            $model = $type === 'purchase_invoice' ? PurchaseInvoice::class : SalesInvoice::class;

            foreach ($model::query()->where('business_id', $business->getKey())->where('status', 'posted')->where('currency', '!=', $business->base_currency)->get() as $invoice) {
                $document = AllocatableDocumentRegistry::resolve($business, $type, $invoice->getKey());

                if ($document !== null && BigDecimal::of((string) $document['outstanding'])->isPositive()) {
                    $currencies[] = (string) $document['currency'];
                }
            }
        }

        foreach (CashAccount::query()->where('business_id', $business->getKey())->where('currency', '!=', $business->base_currency)->get() as $account) {
            if (! BigDecimal::of(CashAccountMovement::balanceFor($account))->isEqualTo(BigDecimal::zero())) {
                $currencies[] = (string) $account->currency;
            }
        }

        return array_values(array_unique($currencies));
    }

    /**
     * The revaluation role lines for one currency, aggregated per
     * position. A zero total difference produces no lines (the
     * record is still created, so a re-run finds it).
     *
     * @param  list<string>  $skippedRoles
     * @return array<int, array{role: string, side: string, amount: string}>
     */
    private function revaluationLines(Business $business, string $currency, BigDecimal $rate, array &$skippedRoles): array
    {
        $lines = [];

        foreach (['purchase_invoice' => 'payables', 'sales_invoice' => 'receivables'] as $type => $counterRole) {
            $model = $type === 'purchase_invoice' ? PurchaseInvoice::class : SalesInvoice::class;

            $recorded = BigDecimal::zero();
            $foreign = BigDecimal::zero();

            foreach ($model::query()->where('business_id', $business->getKey())->where('status', 'posted')->where('currency', $currency)->get() as $invoice) {
                $document = AllocatableDocumentRegistry::resolve($business, $type, $invoice->getKey());

                if ($document === null) {
                    continue;
                }

                $outstanding = BigDecimal::of((string) $document['outstanding']);

                if ($outstanding->isZero()) {
                    continue;
                }

                $foreign = $foreign->plus($outstanding);
                $recorded = $recorded->plus($outstanding->multipliedBy(BigDecimal::of((string) $invoice->exchange_rate)));
            }

            $this->addRevaluationLeg($lines, $counterRole, $foreign, $recorded, $rate, $type === 'purchase_invoice');
        }

        // Foreign cash, per (role, currency): the foreign balance is
        // the accounts' balances, the recorded base is the GL lines
        // on the role's account in that currency.
        foreach (self::CASH_ROLES as $accountType => $role) {
            $accounts = CashAccount::query()
                ->where('business_id', $business->getKey())
                ->where('type', $accountType)
                ->where('currency', $currency)
                ->get();

            if ($accounts->isEmpty()) {
                continue;
            }

            $glAccount = AccountMappingResolver::accountFor($business, $role);

            if ($glAccount === null) {
                $skippedRoles[] = $role;

                continue;
            }

            $foreign = BigDecimal::zero();

            foreach ($accounts as $account) {
                $foreign = $foreign->plus(BigDecimal::of(CashAccountMovement::balanceFor($account)));
            }

            if ($foreign->isZero()) {
                continue;
            }

            $recorded = BigDecimal::of((string) JournalEntryLine::query()
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
                ->where('journal_entries.business_id', $business->getKey())
                ->whereIn('journal_entries.status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED])
                ->where('journal_entry_lines.gl_account_id', $glAccount->getKey())
                ->where('journal_entry_lines.currency', $currency)
                ->selectRaw('COALESCE(SUM(base_debit) - SUM(base_credit), 0) as balance')
                ->value('balance'));

            $this->addRevaluationLeg($lines, $role, $foreign, $recorded, $rate, false, true);
        }

        return $lines;
    }

    /**
     * One revaluation leg. Difference = revalued − recorded.
     * Payables: a rise is a loss (we owe more), a fall is a gain.
     * Receivables and cash: a rise is a gain, a fall is a loss.
     *
     * @param  array<int, array{role: string, side: string, amount: string}>  $lines
     */
    private function addRevaluationLeg(array &$lines, string $counterRole, BigDecimal $foreign, BigDecimal $recorded, BigDecimal $rate, bool $isPayables, bool $isCash = false): void
    {
        if ($foreign->isZero()) {
            return;
        }

        $revalued = $foreign->multipliedBy($rate)->toScale(4, RoundingMode::HalfUp);
        $recorded = $recorded->toScale(4, RoundingMode::HalfUp);
        $difference = $revalued->minus($recorded);

        if ($difference->isZero()) {
            return;
        }

        // For payables a positive difference is a loss; for
        // receivables and cash it is a gain.
        $isGain = $difference->isPositive() !== $isPayables;
        $amount = (string) $difference->abs()->toScale(4);

        if ($isGain) {
            $lines[] = ['role' => $counterRole, 'side' => 'debit', 'amount' => $amount];
            $lines[] = ['role' => 'fx_gain', 'side' => 'credit', 'amount' => $amount];
        } else {
            $lines[] = ['role' => 'fx_loss', 'side' => 'debit', 'amount' => $amount];
            $lines[] = ['role' => $counterRole, 'side' => 'credit', 'amount' => $amount];
        }
    }
}
