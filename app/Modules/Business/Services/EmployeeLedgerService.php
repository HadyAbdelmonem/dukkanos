<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashSession;
use App\Modules\Business\Models\EmployeeAdvance;
use App\Modules\Business\Models\EmployeeCustody;
use App\Modules\Business\Models\EmployeeShortageCharge;
use App\Modules\Identity\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The per-employee ledger (F9.7, E9.11/E9.12): custody, advance
 * and shortage balances, the chronological statement, and the
 * reconciliation against the GL. Nothing here posts — it only
 * reads the documents and the journals the actions already
 * posted.
 *
 * A cash-session shortage charged to an employee is derived,
 * not stored: F9.2 posts the journal (Dr employee receivables
 * 1422 / Cr the cashbox) with source `cash_session` + the
 * session id, and the charge belongs to the session's holder
 * at close (`current_holder_id`, falling back to `closed_by`).
 * A stock-count shortage is stored (`employee_shortage_charges`)
 * because the charge action creates it.
 */
final class EmployeeLedgerService
{
    /**
     * The custody balance still with the employee: issued −
     * settled − returned, from the custody documents.
     */
    public function custodyBalance(Business $business, User $employee): string
    {
        $total = BigDecimal::zero();

        /** @var list<EmployeeCustody> $custodies */
        $custodies = EmployeeCustody::query()
            ->where('business_id', $business->getKey())
            ->where('employee_id', $employee->getKey())
            ->get()
            ->all();

        foreach ($custodies as $custody) {
            $total = $total->plus(BigDecimal::of($custody->remainingAmount()));
        }

        return $total->toScale(4, RoundingMode::HalfUp)->__toString();
    }

    /**
     * The advance balance still owed: issued − repaid, from the
     * advance documents.
     */
    public function advanceBalance(Business $business, User $employee): string
    {
        $total = BigDecimal::zero();

        /** @var list<EmployeeAdvance> $advances */
        $advances = EmployeeAdvance::query()
            ->where('business_id', $business->getKey())
            ->where('employee_id', $employee->getKey())
            ->get()
            ->all();

        foreach ($advances as $advance) {
            $total = $total->plus(BigDecimal::of($advance->remainingAmount()));
        }

        return $total->toScale(4, RoundingMode::HalfUp)->__toString();
    }

    /**
     * The shortage balance: cash-session charges derived from
     * the sessions the employee held, plus stored stock-count
     * charges.
     */
    public function shortageBalance(Business $business, User $employee): string
    {
        $total = BigDecimal::zero();

        foreach ($this->cashSessionCharges($business) as $charge) {
            if ($charge['employee_id'] === (int) $employee->getKey()) {
                $total = $total->plus(BigDecimal::of($charge['amount']));
            }
        }

        $stored = (string) EmployeeShortageCharge::query()
            ->where('business_id', $business->getKey())
            ->where('employee_id', $employee->getKey())
            ->sum('amount');

        return $total->plus(BigDecimal::of($stored))->toScale(4, RoundingMode::HalfUp)->__toString();
    }

    /**
     * The chronological statement: one row per custody issue /
     * settlement / return, advance issue / repayment, and
     * shortage charge, with a running balance. The balance is
     * the employee's total receivable (custody 1421 + advances
     * and shortages 1422) — the two GL accounts are reconciled
     * separately by `reconcile()`.
     *
     * @return list<array{date: string, kind: string, document_number: string, description: string, amount: string, balance: string}>
     */
    public function statement(Business $business, User $employee): array
    {
        /** @var list<array{date: string, kind: string, document_number: string, description: string, amount: string, sort: int}> $rows */
        $rows = [];
        $sort = 0;

        $custodies = EmployeeCustody::query()
            ->where('business_id', $business->getKey())
            ->where('employee_id', $employee->getKey())
            ->with('settlements')
            ->orderBy('issued_date')
            ->orderBy('id')
            ->get();

        foreach ($custodies as $custody) {
            $rows[] = [
                'date' => $custody->issued_date->toDateString(),
                'kind' => 'custody_issue',
                'document_number' => (string) $custody->document_number,
                'description' => (string) ($custody->purpose ?? ''),
                'amount' => BigDecimal::of((string) $custody->amount)->toScale(4)->__toString(),
                'sort' => $sort++,
            ];

            foreach ($custody->settlements as $settlement) {
                $rows[] = [
                    'date' => $settlement->settled_at->toDateString(),
                    'kind' => 'custody_settlement',
                    'document_number' => (string) $custody->document_number,
                    'description' => (string) $settlement->description,
                    'amount' => BigDecimal::of((string) $settlement->amount)->negated()->toScale(4)->__toString(),
                    'sort' => $sort++,
                ];
            }

            if (BigDecimal::of((string) $custody->returned_amount)->isPositive()) {
                $rows[] = [
                    'date' => $custody->returned_at !== null ? $custody->returned_at->toDateString() : $custody->updated_at->toDateString(),
                    'kind' => 'custody_return',
                    'document_number' => (string) $custody->document_number,
                    'description' => '',
                    'amount' => BigDecimal::of((string) $custody->returned_amount)->negated()->toScale(4)->__toString(),
                    'sort' => $sort++,
                ];
            }
        }

        $advances = EmployeeAdvance::query()
            ->where('business_id', $business->getKey())
            ->where('employee_id', $employee->getKey())
            ->with('repayments')
            ->orderBy('issued_date')
            ->orderBy('id')
            ->get();

        foreach ($advances as $advance) {
            $rows[] = [
                'date' => $advance->issued_date->toDateString(),
                'kind' => 'advance_issue',
                'document_number' => (string) $advance->document_number,
                'description' => (string) ($advance->notes ?? ''),
                'amount' => BigDecimal::of((string) $advance->amount)->toScale(4)->__toString(),
                'sort' => $sort++,
            ];

            foreach ($advance->repayments as $repayment) {
                $rows[] = [
                    'date' => $repayment->repaid_at->toDateString(),
                    'kind' => 'advance_repayment',
                    'document_number' => (string) $advance->document_number,
                    'description' => (string) ($repayment->notes ?? ''),
                    'amount' => BigDecimal::of((string) $repayment->amount)->negated()->toScale(4)->__toString(),
                    'sort' => $sort++,
                ];
            }
        }

        foreach ($this->cashSessionCharges($business) as $charge) {
            if ($charge['employee_id'] !== (int) $employee->getKey()) {
                continue;
            }

            $rows[] = [
                'date' => $charge['date'],
                'kind' => 'cash_session_shortage',
                'document_number' => $charge['document_number'],
                'description' => '',
                'amount' => BigDecimal::of($charge['amount'])->toScale(4)->__toString(),
                'sort' => $sort++,
            ];
        }

        $charges = EmployeeShortageCharge::query()
            ->where('business_id', $business->getKey())
            ->where('employee_id', $employee->getKey())
            ->orderBy('charged_at')
            ->orderBy('id')
            ->get();

        foreach ($charges as $charge) {
            $rows[] = [
                'date' => $charge->charged_at->toDateString(),
                'kind' => 'stock_shortage',
                'document_number' => 'CHG-'.str_pad((string) $charge->getKey(), 4, '0', STR_PAD_LEFT),
                'description' => (string) $charge->reason,
                'amount' => BigDecimal::of((string) $charge->amount)->toScale(4)->__toString(),
                'sort' => $sort++,
            ];
        }

        usort($rows, fn (array $a, array $b): int => [$a['date'], $a['sort']] <=> [$b['date'], $b['sort']]);

        $balance = BigDecimal::zero();
        $statement = [];

        foreach ($rows as $row) {
            $balance = $balance->plus(BigDecimal::of($row['amount']));
            $statement[] = [
                'date' => $row['date'],
                'kind' => $row['kind'],
                'document_number' => $row['document_number'],
                'description' => $row['description'],
                'amount' => $row['amount'],
                'balance' => $balance->toScale(4, RoundingMode::HalfUp)->__toString(),
            ];
        }

        return $statement;
    }

    /**
     * Reconcile the per-employee balances with the GL: Σ custody
     * balances vs the 1421 net, Σ advance + shortage balances vs
     * the 1422 net. Both differences must be zero — a non-zero
     * difference is reported, never hidden.
     *
     * @return array{custody_difference: string, receivables_difference: string}
     */
    public function reconcile(Business $business): array
    {
        $employeeIds = $this->employeeIds($business);

        $custodyTotal = BigDecimal::zero();
        $receivablesTotal = BigDecimal::zero();

        foreach ($employeeIds as $employeeId) {
            $employee = User::query()->find($employeeId);

            if ($employee === null) {
                continue;
            }

            $custodyTotal = $custodyTotal->plus(BigDecimal::of($this->custodyBalance($business, $employee)));
            $receivablesTotal = $receivablesTotal
                ->plus(BigDecimal::of($this->advanceBalance($business, $employee)))
                ->plus(BigDecimal::of($this->shortageBalance($business, $employee)));
        }

        $custodyGl = $this->glNet($business, 'custody');
        $receivablesGl = $this->glNet($business, 'employee_receivables');

        return [
            'custody_difference' => $custodyTotal->minus($custodyGl)->toScale(4, RoundingMode::HalfUp)->__toString(),
            'receivables_difference' => $receivablesTotal->minus($receivablesGl)->toScale(4, RoundingMode::HalfUp)->__toString(),
        ];
    }

    /**
     * The employees with any custody, advance or shortage
     * activity in this business.
     *
     * @return list<int>
     */
    public function employeeIds(Business $business): array
    {
        $businessId = (int) $business->getKey();

        $ids = EmployeeCustody::query()->where('business_id', $businessId)->distinct()->pluck('employee_id')->all();
        $ids = array_merge($ids, EmployeeAdvance::query()->where('business_id', $businessId)->distinct()->pluck('employee_id')->all());
        $ids = array_merge($ids, EmployeeShortageCharge::query()->where('business_id', $businessId)->distinct()->pluck('employee_id')->all());

        foreach ($this->cashSessionCharges($business) as $charge) {
            $ids[] = $charge['employee_id'];
        }

        $ids = array_values(array_unique(array_map(fn ($id): int => (int) $id, $ids)));
        sort($ids);

        return $ids;
    }

    /**
     * Cash-session shortage charges, derived: every journal with
     * source `cash_session` whose lines debit the employee
     * receivables account (1422) is a charge, for the session's
     * holder at close, of the 1422 debit. A business-loss
     * shortage debits 5410 instead and never appears here.
     *
     * @return list<array{employee_id: int, amount: string, date: string, document_number: string}>
     */
    public function cashSessionCharges(Business $business): array
    {
        $receivables = AccountMappingResolver::accountFor($business, 'employee_receivables');

        if ($receivables === null) {
            return [];
        }

        $receivablesId = (int) $receivables->getKey();

        $journals = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'cash_session')
            ->with('lines')
            ->get();

        $charges = [];

        foreach ($journals as $journal) {
            $debit = BigDecimal::zero();

            foreach ($journal->lines as $line) {
                if ((int) $line->gl_account_id === $receivablesId) {
                    $debit = $debit->plus(BigDecimal::of((string) $line->debit));
                }
            }

            if ($debit->isLessThanOrEqualTo(BigDecimal::zero())) {
                continue;
            }

            $session = CashSession::query()->find((int) $journal->source_id);

            if ($session === null) {
                continue;
            }

            $employeeId = (int) ($session->current_holder_id ?? $session->closed_by ?? 0);

            if ($employeeId === 0) {
                continue;
            }

            $charges[] = [
                'employee_id' => $employeeId,
                'amount' => $debit->toScale(4, RoundingMode::HalfUp)->__toString(),
                'date' => $session->closed_at !== null
                    ? $session->closed_at->toDateString()
                    : $journal->created_at->toDateString(),
                'document_number' => (string) $journal->document_number,
            ];
        }

        return $charges;
    }

    private function glNet(Business $business, string $role): BigDecimal
    {
        $account = AccountMappingResolver::accountFor($business, $role);

        if ($account === null) {
            return BigDecimal::zero();
        }

        $lines = JournalEntryLine::query()
            ->whereIn('journal_entry_id', function ($query) use ($business) {
                $query->select('id')->from('journal_entries')->where('business_id', $business->getKey());
            })
            ->where('gl_account_id', $account->getKey())
            ->get(['debit', 'credit']);

        $net = BigDecimal::zero();

        foreach ($lines as $line) {
            $net = $net
                ->plus(BigDecimal::of((string) $line->debit))
                ->minus(BigDecimal::of((string) $line->credit));
        }

        return $net->toScale(4, RoundingMode::HalfUp);
    }
}
