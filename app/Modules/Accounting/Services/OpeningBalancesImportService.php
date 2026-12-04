<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Models\Business;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Opening-balances CSV import (F12.8). Parses a `gl_account_code, side,
 * amount` file with native fgetcsv (BOM-tolerant, the F11.4 pattern),
 * resolves each code against the business's chart, and returns the
 * validated rows plus row-level errors, totals, and the equity plug
 * (the difference `PostOpeningBalancesAction` sends to opening-balance
 * equity 3300 so the entry balances).
 *
 * The side accepts English (`debit`/`credit`) and Arabic (`مدين`/`دائن`).
 * Amounts must be positive with at most 4 decimal places.
 */
final class OpeningBalancesImportService
{
    /** Maximum data rows per file (F12.9): beyond this, the file is refused. */
    public const MAX_ROWS = 500;

    /**
     * @return array{rows: list<array{line: int, gl_account_id: int, code: string, account_name: string, side: string, amount: string}>, errors: list<array{line: int, message: string}>, debit_total: string, credit_total: string, plug: string, plug_side: string}
     */
    public function parse(string $csv, Business $business): array
    {
        $businessId = (int) $business->getKey();
        $rows = [];
        $errors = [];
        $debitTotal = BigDecimal::zero();
        $creditTotal = BigDecimal::zero();

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return $this->result($rows, [['line' => 0, 'message' => (string) trans('opening_import.unreadable')]], $debitTotal, $creditTotal);
        }

        fwrite($stream, $csv);
        rewind($stream);

        $lineNumber = 0;
        $headerSeen = false;
        $dataRows = 0;

        while (($fields = fgetcsv($stream)) !== false) {
            $lineNumber++;

            if ($lineNumber === 1) {
                $fields[0] = $this->stripBom((string) ($fields[0] ?? ''));
            }

            $fields = array_map(fn ($field): string => trim((string) $field), $fields);

            if ($fields === ['']) {
                continue;
            }

            if (! $headerSeen) {
                $headerSeen = true;
                if (array_slice($fields, 0, 3) !== ['gl_account_code', 'side', 'amount']) {
                    $errors[] = ['line' => $lineNumber, 'message' => (string) trans('opening_import.bad_header')];
                }

                continue;
            }

            // Row ceiling (F12.9): an opening entry with more than 500
            // lines is a data problem, not a real opening balance — and
            // an unbounded file would be parsed entirely into memory
            // and posted as one journal.
            $dataRows++;
            if ($dataRows > self::MAX_ROWS) {
                $errors[] = ['line' => $lineNumber, 'message' => (string) trans('opening_import.too_many_rows', ['max' => self::MAX_ROWS])];
                break;
            }

            $this->parseRow($fields, $lineNumber, $businessId, $rows, $errors, $debitTotal, $creditTotal);
        }

        fclose($stream);

        if (! $headerSeen) {
            $errors[] = ['line' => 0, 'message' => (string) trans('opening_import.empty_file')];
        }

        if ($rows === [] && $errors === []) {
            $errors[] = ['line' => 0, 'message' => (string) trans('opening_import.empty_file')];
        }

        return $this->result($rows, $errors, $debitTotal, $creditTotal);
    }

    /**
     * @param  list<array{line: int, gl_account_id: int, code: string, account_name: string, side: string, amount: string}>  $rows
     * @param  list<array{line: int, message: string}>  $errors
     * @return array{rows: list<array{line: int, gl_account_id: int, code: string, account_name: string, side: string, amount: string}>, errors: list<array{line: int, message: string}>, debit_total: string, credit_total: string, plug: string, plug_side: string}
     */
    private function result(array $rows, array $errors, BigDecimal $debitTotal, BigDecimal $creditTotal): array
    {
        $difference = $debitTotal->minus($creditTotal);

        return [
            'rows' => $rows,
            'errors' => $errors,
            'debit_total' => (string) $debitTotal->toScale(4, RoundingMode::HalfUp),
            'credit_total' => (string) $creditTotal->toScale(4, RoundingMode::HalfUp),
            'plug' => (string) $difference->abs()->toScale(4, RoundingMode::HalfUp),
            // Debits exceed credits → the plug is a CREDIT to equity.
            'plug_side' => $difference->isPositive() ? 'credit' : 'debit',
        ];
    }

    /**
     * @param  list<string>  $fields
     * @param  list<array{line: int, gl_account_id: int, code: string, account_name: string, side: string, amount: string}>  $rows
     * @param  list<array{line: int, message: string}>  $errors
     */
    private function parseRow(array $fields, int $lineNumber, int $businessId, array &$rows, array &$errors, BigDecimal &$debitTotal, BigDecimal &$creditTotal): void
    {
        if (count($fields) < 3) {
            $errors[] = ['line' => $lineNumber, 'message' => (string) trans('opening_import.row_columns')];

            return;
        }

        [$code, $sideRaw, $amountRaw] = $fields;

        $account = ChartOfAccount::query()
            ->where('business_id', $businessId)
            ->where('code', $code)
            ->where('is_active', true)
            ->first();

        if ($account === null) {
            $errors[] = ['line' => $lineNumber, 'message' => (string) trans('opening_import.account_not_found', ['code' => $code])];

            return;
        }

        $side = match (mb_strtolower($sideRaw)) {
            'debit', 'مدين' => 'debit',
            'credit', 'دائن' => 'credit',
            default => null,
        };

        if ($side === null) {
            $errors[] = ['line' => $lineNumber, 'message' => (string) trans('opening_import.bad_side')];

            return;
        }

        if (! preg_match('/^\d+(\.\d{1,4})?$/', $amountRaw)) {
            $errors[] = ['line' => $lineNumber, 'message' => (string) trans('opening_import.bad_amount')];

            return;
        }

        $amount = BigDecimal::of($amountRaw);

        if ($amount->isZero() || $amount->isNegative()) {
            $errors[] = ['line' => $lineNumber, 'message' => (string) trans('opening_import.bad_amount')];

            return;
        }

        $rows[] = [
            'line' => $lineNumber,
            'gl_account_id' => (int) $account->getKey(),
            'code' => $code,
            'account_name' => $account->name_ar,
            'side' => $side,
            'amount' => (string) $amount->toScale(4, RoundingMode::HalfUp),
        ];

        if ($side === 'debit') {
            $debitTotal = $debitTotal->plus($amount);
        } else {
            $creditTotal = $creditTotal->plus($amount);
        }
    }

    private function stripBom(string $value): string
    {
        return str_starts_with($value, "\xEF\xBB\xBF") ? substr($value, 3) : $value;
    }
}
