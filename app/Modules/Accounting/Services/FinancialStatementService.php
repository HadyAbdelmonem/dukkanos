<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Accounting\Support\JournalSourceLink;
use App\Modules\Business\Models\Business;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Financial statements (F11.1). Read-only over posted journals:
 * every figure is a sum of `journal_entry_lines.base_debit /
 * base_credit` for entries that were posted — `posted` and
 * `reversed` alike, because a reversed journal stays part of the
 * history it happened in and its correction is a separate posted
 * entry dated when it was made (D1). Entry
 * date is `journal_entries.created_at` (UTC), bounded by
 * Cairo-day ranges computed by the caller (D2). Amounts are
 * base amounts in the business currency (D3).
 *
 * @phpstan-type StatementRow array<string, mixed>
 * @phpstan-type StatementResult array{columns: list<array{key: string, label: string}>, rows: list<StatementRow>, totals: array<string, string>, note: string|null}
 */
final class FinancialStatementService
{
    /** Cash GL roles: every leg on one of these is a cash leg (D5). */
    private const CASH_ROLES = [
        'cashbox',
        'bank_account',
        'instapay',
        'vodafone_cash',
        'wallet',
        'card_clearing',
        'custody_account',
    ];

    /** Financing counterparts: owner equity legs (D5). */
    private const FINANCING_ROLES = [
        'owner_capital',
        'owner_drawings',
    ];

    /** @return StatementResult */
    public function trialBalance(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId, string $from, string $to): array
    {
        $opening = $this->sumsByAccount($business, null, $start, $branchId);
        $period = $this->sumsByAccount($business, $start, $end, $branchId);

        $rows = [];
        $totals = [
            'opening_debit' => BigDecimal::zero(),
            'opening_credit' => BigDecimal::zero(),
            'debit' => BigDecimal::zero(),
            'credit' => BigDecimal::zero(),
            'closing_debit' => BigDecimal::zero(),
            'closing_credit' => BigDecimal::zero(),
        ];

        foreach ($this->accounts($business) as $account) {
            $id = (int) $account->getKey();
            $open = $opening[$id] ?? ['debit' => BigDecimal::zero(), 'credit' => BigDecimal::zero()];
            $per = $period[$id] ?? ['debit' => BigDecimal::zero(), 'credit' => BigDecimal::zero()];

            $openNet = $open['debit']->minus($open['credit']);
            $closeNet = $openNet->plus($per['debit'])->minus($per['credit']);

            if ($openNet->isZero() && $per['debit']->isZero() && $per['credit']->isZero()) {
                continue;
            }

            [$openDebit, $openCredit] = $this->splitBySide($openNet);
            [$closeDebit, $closeCredit] = $this->splitBySide($closeNet);

            $totals['opening_debit'] = $totals['opening_debit']->plus($openDebit);
            $totals['opening_credit'] = $totals['opening_credit']->plus($openCredit);
            $totals['debit'] = $totals['debit']->plus($per['debit']);
            $totals['credit'] = $totals['credit']->plus($per['credit']);
            $totals['closing_debit'] = $totals['closing_debit']->plus($closeDebit);
            $totals['closing_credit'] = $totals['closing_credit']->plus($closeCredit);

            $rows[] = [
                'kind' => 'account',
                'account_id' => $id,
                'name' => $account->code.' — '.$account->name_ar,
                'opening_debit' => $this->str($openDebit),
                'opening_credit' => $this->str($openCredit),
                'debit' => $this->str($per['debit']),
                'credit' => $this->str($per['credit']),
                'closing_debit' => $this->str($closeDebit),
                'closing_credit' => $this->str($closeCredit),
                'url' => $this->generalLedgerUrl($business, $from, $to, $branchId, $id),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'opening_debit', 'opening_credit', 'debit', 'credit', 'closing_debit', 'closing_credit']),
            'rows' => $rows,
            'totals' => array_map(fn (BigDecimal $v): string => $this->str($v), $totals),
            'note' => (string) trans('reports.note_trial_balance'),
        ];
    }

    /** @return StatementResult */
    public function generalLedger(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId, ?int $accountId): array
    {
        $tz = $business->timezone ?: 'Africa/Cairo';
        $rows = [];
        $totalDebit = BigDecimal::zero();
        $totalCredit = BigDecimal::zero();

        $account = $accountId !== null
            ? ChartOfAccount::query()->where('business_id', $business->getKey())->find($accountId)
            : null;

        $running = BigDecimal::zero();

        // Opening sums, read once: the picked account's own opening
        // for its first row, and the net across every account so the
        // closing line at the foot is meaningful for the whole
        // ledger as well (a balanced ledger closes at zero).
        $opening = $this->sumsByAccount($business, null, $start, $branchId);

        if ($account !== null) {
            $accountOpening = $opening[(int) $account->getKey()]
                ?? ['debit' => BigDecimal::zero(), 'credit' => BigDecimal::zero()];
            $running = $this->normalNet($account, $accountOpening['debit'], $accountOpening['credit']);
            $rows[] = [
                'kind' => 'line',
                'date' => null,
                'entry' => null,
                'document_type' => null,
                'name' => (string) trans('reports.row_opening_balance'),
                'description' => null,
                'debit' => null,
                'credit' => null,
                'balance' => $this->str($running),
            ];
        }

        $openingNet = BigDecimal::zero();

        foreach ($opening as $sums) {
            $openingNet = $openingNet->plus($sums['debit'])->minus($sums['credit']);
        }

        /** @var Collection<int, JournalEntryLine> $lines */
        $lines = $this->postedLines($business, $start, $end, $branchId, $accountId);

        foreach ($lines as $line) {
            $entry = $line->entry;
            $debit = BigDecimal::of((string) $line->base_debit);
            $credit = BigDecimal::of((string) $line->base_credit);
            $totalDebit = $totalDebit->plus($debit);
            $totalCredit = $totalCredit->plus($credit);

            if ($account !== null) {
                $running = $account->normal_balance === ChartOfAccount::NORMAL_DEBIT
                    ? $running->plus($debit)->minus($credit)
                    : $running->plus($credit)->minus($debit);
            }

            $source = JournalSourceLink::for($business, $entry);
            $description = $line->description ?: $entry->description;
            $rows[] = [
                'kind' => 'line',
                'date' => $entry->created_at->copy()->setTimezone($tz)->format('Y-m-d H:i'),
                'entry' => (string) $entry->document_number,
                'document_type' => $this->sourceTypeLabel((string) $entry->source_type),
                'name' => $line->account->code.' — '.$line->account->name_ar,
                'description' => ($description === null || $description === '') ? null : (string) $description,
                'debit' => $this->str($debit),
                'credit' => $this->str($credit),
                'balance' => $account !== null ? $this->str($running) : null,
                'url' => $source['url'] ?? route('businesses.accounting.journals.show', [$business, $entry]),
            ];
        }

        // Closing balance at the foot: the picked account's own
        // closing balance, or the net of every account (zero when
        // the whole ledger balances).
        $closing = $account !== null
            ? $running
            : $openingNet->plus($totalDebit)->minus($totalCredit);

        return [
            'columns' => $this->columns(['date', 'entry', 'document_type', 'name', 'description', 'debit', 'credit', 'balance']),
            'rows' => $rows,
            'totals' => ['debit' => $this->str($totalDebit), 'credit' => $this->str($totalCredit)],
            // The closing balance rides with the totals, not inside the
            // row list: the screen prints it in the footer under the
            // last page, and an export appends it as a final row.
            'closing' => [
                'label' => (string) trans($account !== null ? 'reports.row_closing_balance' : 'reports.row_closing_balance_net'),
                'value' => $this->str($closing),
            ],
            'note' => (string) trans('reports.note_general_ledger'),
        ];
    }

    /** @return StatementResult */
    public function incomeStatement(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $period = $this->sumsByAccount($business, $start, $end, $branchId);

        $rows = [];
        $totalRevenue = BigDecimal::zero();
        $rows[] = $this->sectionRow((string) trans('reports.section_revenue'));
        foreach ($this->accounts($business, ChartOfAccount::TYPE_REVENUE) as $account) {
            $net = $this->periodNet($account, $period);
            if ($net === null) {
                continue;
            }
            $totalRevenue = $totalRevenue->plus($net);
            $rows[] = $this->accountRow($account, $net);
        }
        $rows[] = $this->totalRow((string) trans('reports.total_revenue'), $totalRevenue);

        $totalExpenses = BigDecimal::zero();
        $rows[] = $this->sectionRow((string) trans('reports.section_expenses'));
        foreach ($this->accounts($business, ChartOfAccount::TYPE_EXPENSE) as $account) {
            $net = $this->periodNet($account, $period);
            if ($net === null) {
                continue;
            }
            $totalExpenses = $totalExpenses->plus($net);
            $rows[] = $this->accountRow($account, $net);
        }
        $rows[] = $this->totalRow((string) trans('reports.total_expenses'), $totalExpenses);

        $netIncome = $totalRevenue->minus($totalExpenses);
        $rows[] = $this->totalRow((string) trans('reports.total_net_income'), $netIncome);

        return [
            'columns' => $this->columns(['name', 'amount']),
            'rows' => $rows,
            'totals' => [],
            'note' => (string) trans('reports.note_income_statement'),
        ];
    }

    /** @return StatementResult */
    public function balanceSheet(Business $business, CarbonImmutable $end, ?int $branchId): array
    {
        $closing = $this->sumsByAccount($business, null, $end, $branchId);

        $rows = [];
        $totalAssets = BigDecimal::zero();
        $rows[] = $this->sectionRow((string) trans('reports.section_assets'));
        foreach ($this->accounts($business, ChartOfAccount::TYPE_ASSET) as $account) {
            $net = $this->closingNet($account, $closing);
            if ($net === null) {
                continue;
            }
            $totalAssets = $totalAssets->plus($net);
            $rows[] = $this->accountRow($account, $net);
        }
        $rows[] = $this->totalRow((string) trans('reports.total_assets'), $totalAssets);

        $totalLiabilities = BigDecimal::zero();
        $rows[] = $this->sectionRow((string) trans('reports.section_liabilities'));
        foreach ($this->accounts($business, ChartOfAccount::TYPE_LIABILITY) as $account) {
            $net = $this->closingNet($account, $closing);
            if ($net === null) {
                continue;
            }
            $totalLiabilities = $totalLiabilities->plus($net);
            $rows[] = $this->accountRow($account, $net);
        }
        $rows[] = $this->totalRow((string) trans('reports.total_liabilities'), $totalLiabilities);

        $totalEquity = BigDecimal::zero();
        $rows[] = $this->sectionRow((string) trans('reports.section_equity'));
        foreach ($this->accounts($business, ChartOfAccount::TYPE_EQUITY) as $account) {
            $net = $this->closingNet($account, $closing);
            if ($net === null) {
                continue;
            }
            $totalEquity = $totalEquity->plus($net);
            $rows[] = $this->accountRow($account, $net);
        }
        // Cumulative net income to the period end lives in the
        // un-closed revenue/expense accounts (F11.2 will move it
        // to retained earnings at year-end).
        $netIncome = $this->cumulativeNetIncome($business, $end, $branchId);
        $totalEquity = $totalEquity->plus($netIncome);
        $rows[] = [
            'kind' => 'account',
            'name' => (string) trans('reports.row_net_income_cumulative'),
            'amount' => $this->str($netIncome),
        ];
        $rows[] = $this->totalRow((string) trans('reports.total_equity'), $totalEquity);

        $rows[] = $this->totalRow(
            (string) trans('reports.total_liabilities_equity'),
            $totalLiabilities->plus($totalEquity),
        );

        return [
            'columns' => $this->columns(['name', 'amount']),
            'rows' => $rows,
            'totals' => [],
            'note' => (string) trans('reports.note_balance_sheet'),
        ];
    }

    /** @return StatementResult */
    public function cashFlow(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $cashIds = $this->cashAccountIds($business);
        $financingIds = $this->roleAccountIds($business, self::FINANCING_ROLES);

        $opening = $this->cashNet($business, null, $start, $branchId, $cashIds);

        /** @var Collection<int, JournalEntryLine> $lines */
        $lines = $this->postedLines($business, $start, $end, $branchId, null, $cashIds)
            ->loadMissing(['entry.lines.account']);

        $sections = [
            'operating' => ['label' => (string) trans('reports.section_operating'), 'rows' => [], 'total' => BigDecimal::zero()],
            'investing' => ['label' => (string) trans('reports.section_investing'), 'rows' => [], 'total' => BigDecimal::zero()],
            'financing' => ['label' => (string) trans('reports.section_financing'), 'rows' => [], 'total' => BigDecimal::zero()],
        ];

        $netChange = BigDecimal::zero();

        foreach ($lines as $line) {
            $entry = $line->entry;
            $amount = BigDecimal::of((string) $line->base_debit)->minus(BigDecimal::of((string) $line->base_credit));

            // Cash-to-cash legs (internal transfers) net to zero
            // and are excluded from the sections (D5).
            $counterparts = $entry->lines->filter(fn (JournalEntryLine $l): bool => ! isset($cashIds[(int) $l->gl_account_id]));
            if ($counterparts->isEmpty()) {
                continue;
            }

            $section = 'operating';
            foreach ($counterparts as $counterpart) {
                $counterpartId = (int) $counterpart->gl_account_id;
                if (isset($financingIds[$counterpartId])) {
                    $section = 'financing';
                    break;
                }
                if (str_starts_with((string) $counterpart->account->code, '16')) {
                    $section = 'investing';
                    break;
                }
            }

            $counterpartName = $counterparts->first()->account->code.' — '.$counterparts->first()->account->name_ar;
            $sections[$section]['rows'][] = [
                'kind' => 'account',
                'name' => $line->account->code.' — '.$line->account->name_ar.' — '.$counterpartName,
                'amount' => $this->str($amount),
            ];
            $sections[$section]['total'] = $sections[$section]['total']->plus($amount);
            $netChange = $netChange->plus($amount);
        }

        $rows = [];
        foreach ($sections as $section) {
            $rows[] = $this->sectionRow($section['label']);
            array_push($rows, ...$section['rows']);
            $rows[] = $this->totalRow($section['label'], $section['total']);
        }

        $closing = $opening->plus($netChange);
        $rows[] = $this->totalRow((string) trans('reports.total_net_change'), $netChange);
        $rows[] = $this->totalRow((string) trans('reports.row_opening_cash'), $opening);
        $rows[] = $this->totalRow((string) trans('reports.row_closing_cash'), $closing);

        return [
            'columns' => $this->columns(['name', 'amount']),
            'rows' => $rows,
            'totals' => [],
            'note' => (string) trans('reports.note_cash_flow'),
        ];
    }

    // -- Shared helpers -------------------------------------------------

    /**
     * Posted journal lines for one business in
     * [from, to), optionally narrowed to a branch, one account,
     * or a set of accounts. Lines carry their entry + account.
     *
     * @param  array<int, true>|null  $accountIds
     * @return Collection<int, JournalEntryLine>
     */
    private function postedLines(Business $business, ?CarbonImmutable $from, ?CarbonImmutable $to, ?int $branchId, ?int $accountId = null, ?array $accountIds = null): Collection
    {
        $query = JournalEntryLine::query()
            ->with(['entry', 'account'])
            ->whereHas('entry', function ($query) use ($business, $from, $to, $branchId): void {
                $query->where('business_id', $business->getKey())
                    ->whereIn('status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED]);
                if ($from !== null) {
                    $query->where('created_at', '>=', $from);
                }
                if ($to !== null) {
                    $query->where('created_at', '<', $to);
                }
                if ($branchId !== null) {
                    $query->where('branch_id', $branchId);
                }
            })
            ->orderBy('id');

        if ($accountId !== null) {
            $query->where('gl_account_id', $accountId);
        }

        if ($accountIds !== null) {
            $query->whereIn('gl_account_id', array_keys($accountIds));
        }

        /** @var Collection<int, JournalEntryLine> $lines */
        $lines = $query->get();

        // Deterministic order: entry date, then entry, then line. A bare
        // closure in this list is read as a COMPARATOR, so each entry has
        // to return a comparison result — a key extractor there leaves the
        // lines unordered and the running balance accumulating backwards.
        return $lines->sortBy([
            fn (JournalEntryLine $a, JournalEntryLine $b): int => $a->entry->created_at->format('Y-m-d H:i:s.u')
                <=> $b->entry->created_at->format('Y-m-d H:i:s.u'),
            fn (JournalEntryLine $a, JournalEntryLine $b): int => (int) $a->journal_entry_id <=> (int) $b->journal_entry_id,
            fn (JournalEntryLine $a, JournalEntryLine $b): int => (int) $a->getKey() <=> (int) $b->getKey(),
        ])->values();
    }

    /**
     * Base debit/credit sums per GL account for posted lines in
     * [from, to).
     *
     * One grouped query, not one hydrated model per line: a busy
     * shop's year is millions of journal lines, and loading them
     * into PHP is what ran the statements out of memory (audit,
     * 18 Dec 2026). Only the account id and the two sums come back.
     *
     * Exactness: SQLite stores `numeric` columns as REAL, so
     * SUM(base_debit) would add floats (899.3499999999999 instead
     * of 899.35). On SQLite the sums are therefore taken in
     * ten-thousandths — ROUND(amount * 10000) as an INTEGER — and
     * divided back to 4 decimals, which is exact for money. On
     * MySQL/MariaDB the column is DECIMAL and SUM is exact already.
     *
     * @return array<int, array{debit: BigDecimal, credit: BigDecimal}>
     */
    private function sumsByAccount(Business $business, ?CarbonImmutable $from, ?CarbonImmutable $to, ?int $branchId): array
    {
        $sqlite = DB::connection()->getDriverName() === 'sqlite';

        $query = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->where('journal_entries.business_id', $business->getKey())
            ->whereIn('journal_entries.status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED]);

        if ($from !== null) {
            $query->where('journal_entries.created_at', '>=', $from);
        }

        if ($to !== null) {
            $query->where('journal_entries.created_at', '<', $to);
        }

        if ($branchId !== null) {
            $query->where('journal_entries.branch_id', $branchId);
        }

        $rows = $query
            ->groupBy('journal_entry_lines.gl_account_id')
            ->select([
                'journal_entry_lines.gl_account_id as gl_account_id',
                DB::raw($sqlite
                    ? 'SUM(CAST(ROUND(journal_entry_lines.base_debit * 10000) AS INTEGER)) as debit_units, '
                        .'SUM(CAST(ROUND(journal_entry_lines.base_credit * 10000) AS INTEGER)) as credit_units'
                    : 'SUM(journal_entry_lines.base_debit) as debit_units, '
                        .'SUM(journal_entry_lines.base_credit) as credit_units'),
            ])
            ->get();

        $sums = [];
        foreach ($rows as $row) {
            $sums[(int) $row->gl_account_id] = [
                'debit' => $this->summedMoney((string) $row->debit_units, $sqlite),
                'credit' => $this->summedMoney((string) $row->credit_units, $sqlite),
            ];
        }

        return $sums;
    }

    /** A SQL sum back to exact 4-decimal money (see sumsByAccount). */
    private function summedMoney(string $sum, bool $sqlite): BigDecimal
    {
        if ($sum === '') {
            return BigDecimal::zero();
        }

        return $sqlite
            ? BigDecimal::of($sum)->dividedBy(10000, 4)
            : BigDecimal::of($sum)->toScale(4, RoundingMode::HALF_UP);
    }

    /** @return Collection<int, ChartOfAccount> */
    private function accounts(Business $business, ?string $type = null): Collection
    {
        $query = ChartOfAccount::query()
            ->where('business_id', $business->getKey())
            ->orderBy('code');

        if ($type !== null) {
            $query->where('account_type', $type);
        }

        /** @var Collection<int, ChartOfAccount> $accounts */
        $accounts = $query->get();

        return $accounts;
    }

    /**
     * Net of one account over a period, signed by the account
     * TYPE (D9): assets and expenses are debit-positive,
     * liabilities, equity and revenue are credit-positive — so
     * a contra account reduces its own section (drawings 3200
     * subtract from equity; sales returns 4200 subtract from
     * revenue). Null when the account has no activity.
     *
     * @param  array<int, array{debit: BigDecimal, credit: BigDecimal}>  $sums
     */
    private function periodNet(ChartOfAccount $account, array $sums): ?BigDecimal
    {
        $sum = $sums[(int) $account->getKey()] ?? null;
        if ($sum === null || ($sum['debit']->isZero() && $sum['credit']->isZero())) {
            return null;
        }

        return $this->typeSignedNet($account->account_type, $sum['debit'], $sum['credit']);
    }

    /**
     * Closing net of one account (all posted lines before the
     * bound, via the pre-computed sums); null when untouched.
     *
     * @param  array<int, array{debit: BigDecimal, credit: BigDecimal}>  $sums
     */
    private function closingNet(ChartOfAccount $account, array $sums): ?BigDecimal
    {
        return $this->periodNet($account, $sums);
    }

    private function cumulativeNetIncome(Business $business, CarbonImmutable $end, ?int $branchId): BigDecimal
    {
        $closing = $this->sumsByAccount($business, null, $end, $branchId);
        $revenue = BigDecimal::zero();
        $expenses = BigDecimal::zero();

        foreach ($this->accounts($business, ChartOfAccount::TYPE_REVENUE) as $account) {
            $net = $this->periodNet($account, $closing);
            if ($net !== null) {
                $revenue = $revenue->plus($net);
            }
        }
        foreach ($this->accounts($business, ChartOfAccount::TYPE_EXPENSE) as $account) {
            $net = $this->periodNet($account, $closing);
            if ($net !== null) {
                $expenses = $expenses->plus($net);
            }
        }

        return $revenue->minus($expenses);
    }

    /** @return array<int, true> */
    private function cashAccountIds(Business $business): array
    {
        return $this->roleAccountIds($business, self::CASH_ROLES);
    }

    /**
     * @param  list<string>  $roles
     * @return array<int, true>
     */
    private function roleAccountIds(Business $business, array $roles): array
    {
        $ids = [];
        foreach ($roles as $role) {
            $account = AccountMappingResolver::accountFor($business, $role);
            if ($account !== null) {
                $ids[(int) $account->getKey()] = true;
            }
        }

        return $ids;
    }

    /**
     * Net cash (debit − credit) over cash accounts in [from, to).
     *
     * @param  array<int, true>  $cashIds
     */
    private function cashNet(Business $business, ?CarbonImmutable $from, ?CarbonImmutable $to, ?int $branchId, array $cashIds): BigDecimal
    {
        $net = BigDecimal::zero();
        foreach ($this->postedLines($business, $from, $to, $branchId, null, $cashIds) as $line) {
            $net = $net->plus(BigDecimal::of((string) $line->base_debit))
                ->minus(BigDecimal::of((string) $line->base_credit));
        }

        return $net;
    }

    /**
     * Signed net by account TYPE (D9): asset/expense accounts
     * are debit-positive; liability/equity/revenue accounts
     * are credit-positive.
     */
    private function typeSignedNet(string $type, BigDecimal $debit, BigDecimal $credit): BigDecimal
    {
        return in_array($type, [ChartOfAccount::TYPE_ASSET, ChartOfAccount::TYPE_EXPENSE], true)
            ? $debit->minus($credit)
            : $credit->minus($debit);
    }

    /**
     * Signed net on the account's normal side
     * (debit-normal: debit − credit; credit-normal: the reverse).
     */
    private function normalNet(ChartOfAccount $account, BigDecimal $debit, BigDecimal $credit): BigDecimal
    {
        return $account->normal_balance === ChartOfAccount::NORMAL_DEBIT
            ? $debit->minus($credit)
            : $credit->minus($debit);
    }

    /**
     * Split a signed net into its debit/credit side
     * (a negative net lands on the other side).
     *
     * @return array{0: BigDecimal, 1: BigDecimal}
     */
    private function splitBySide(BigDecimal $net): array
    {
        return $net->isNegative()
            ? [BigDecimal::zero(), $net->abs()]
            : [$net, BigDecimal::zero()];
    }

    private function generalLedgerUrl(Business $business, string $from, string $to, ?int $branchId, int $accountId): string
    {
        $params = ['from' => $from, 'to' => $to, 'account_id' => $accountId];
        if ($branchId !== null) {
            $params['branch_id'] = $branchId;
        }

        return route('businesses.reports.show', [$business, 'general_ledger'], false).'?'.http_build_query($params);
    }

    /** @return StatementRow */
    private function sectionRow(string $label): array
    {
        return ['kind' => 'section', 'name' => $label, 'amount' => null];
    }

    /** @return StatementRow */
    private function totalRow(string $label, BigDecimal $amount): array
    {
        return ['kind' => 'total', 'name' => $label, 'amount' => $this->str($amount)];
    }

    /** @return StatementRow */
    private function accountRow(ChartOfAccount $account, BigDecimal $amount): array
    {
        return [
            'kind' => 'account',
            'name' => $account->code.' — '.$account->name_ar,
            'amount' => $this->str($amount),
        ];
    }

    /**
     * @param  list<string>  $keys
     * @return list<array{key: string, label: string}>
     */
    private function columns(array $keys): array
    {
        return array_map(fn (string $key): array => [
            'key' => $key,
            'label' => (string) trans('reports.col_'.$key),
        ], $keys);
    }

    private function str(BigDecimal $value): string
    {
        return (string) $value->toScale(4, RoundingMode::HalfUp);
    }

    /** The Arabic label of a journal source type, or the raw type when no label exists. */
    private function sourceTypeLabel(string $sourceType): string
    {
        $key = 'accounting.source_type_'.$sourceType;

        return trans()->has($key) ? (string) trans($key) : $sourceType;
    }
}
