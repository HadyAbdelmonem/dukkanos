<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\BankStatement;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Identity\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Validation\ValidationException;

/**
 * Imports a bank/wallet statement from CSV text (F11.4, D1/D5/D10):
 * header `date,reference,description,amount`; the stated closing
 * must equal opening + the sum of the lines, and the period must
 * not overlap another statement for the same account. The import
 * records the bank's view — it posts NOTHING.
 */
final class ImportBankStatementAction extends Action
{
    protected function handle(mixed ...$args): BankStatement
    {
        /** @var Business $business */
        /** @var CashAccount $account */
        /** @var array{period_from: string, period_to: string, opening_balance: string, closing_balance: string, source_filename: string|null} $header */
        /** @var User $actor */
        [$business, $account, $header, $csvText, $actor] = $args;

        if ((int) $account->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('bank_statements.account_foreign'),
            ]);
        }

        $periodFrom = CarbonImmutable::parse($header['period_from'])->startOfDay();
        $periodTo = CarbonImmutable::parse($header['period_to'])->startOfDay();

        if ($periodTo->isBefore($periodFrom)) {
            throw ValidationException::withMessages([
                'period_to' => trans('bank_statements.period_reversed'),
            ]);
        }

        $overlap = BankStatement::query()
            ->where('cash_account_id', $account->getKey())
            ->where('period_from', '<=', $periodTo->toDateString())
            ->where('period_to', '>=', $periodFrom->toDateString())
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'period_from' => trans('bank_statements.period_overlaps'),
            ]);
        }

        $lines = self::parseCsv($csvText);

        if ($lines === []) {
            throw ValidationException::withMessages([
                'file' => trans('bank_statements.csv_empty'),
            ]);
        }

        $sum = BigDecimal::zero();
        foreach ($lines as $line) {
            $sum = $sum->plus(BigDecimal::of($line['amount']));
        }

        $computed = BigDecimal::of($header['opening_balance'])->plus($sum);

        if ($computed->compareTo(BigDecimal::of($header['closing_balance'])) !== 0) {
            throw ValidationException::withMessages([
                'closing_balance' => trans('bank_statements.closing_mismatch', [
                    'computed' => $computed->toScale(4)->__toString(),
                ]),
            ]);
        }

        $statement = BankStatement::query()->create([
            'business_id' => $business->getKey(),
            'cash_account_id' => $account->getKey(),
            'period_from' => $periodFrom->toDateString(),
            'period_to' => $periodTo->toDateString(),
            'opening_balance' => $header['opening_balance'],
            'closing_balance' => $header['closing_balance'],
            'status' => BankStatement::STATUS_DRAFT,
            'source_filename' => $header['source_filename'],
            'imported_by' => $actor->getKey(),
        ]);

        foreach ($lines as $line) {
            $statement->items()->create($line);
        }

        return $statement;
    }

    /**
     * Parses the CSV contract (D1): header row `date,reference,
     * description,amount` (case-insensitive, BOM-tolerant); `date`
     * is Y-m-d and not in the future; `amount` is a signed decimal
     * (a leading + is optional, parentheses mean negative).
     *
     * @return list<array{occurred_on: string, reference: string|null, description: string|null, amount: string}>
     */
    public static function parseCsv(string $csvText): array
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw ValidationException::withMessages([
                'file' => trans('bank_statements.csv_unreadable'),
            ]);
        }

        fwrite($stream, $csvText);
        rewind($stream);

        $header = fgetcsv($stream);
        if ($header === false) {
            fclose($stream);

            throw ValidationException::withMessages([
                'file' => trans('bank_statements.csv_empty'),
            ]);
        }

        $header = array_map(
            static fn (mixed $cell): string => mb_strtolower(trim((string) $cell, " \t\r\n\x00\x0B\xEF\xBB\xBF")),
            $header,
        );

        if ($header !== ['date', 'reference', 'description', 'amount']) {
            fclose($stream);

            throw ValidationException::withMessages([
                'file' => trans('bank_statements.csv_bad_header'),
            ]);
        }

        $lines = [];
        $rowNumber = 1;
        while (($row = fgetcsv($stream)) !== false) {
            $rowNumber++;

            if ($row === [null] || $row === ['']) {
                continue;
            }

            if (count($row) !== 4) {
                fclose($stream);

                throw ValidationException::withMessages([
                    'file' => trans('bank_statements.csv_bad_row', ['row' => $rowNumber]),
                ]);
            }

            [$date, $reference, $description, $amount] = array_map(
                static fn (mixed $cell): string => trim((string) $cell),
                $row,
            );

            // Carbon 3 throws on a bad format (it does not
            // return false), so the parse is guarded.
            try {
                $parsed = CarbonImmutable::createFromFormat('Y-m-d', $date);
            } catch (InvalidFormatException) {
                $parsed = false;
            }

            if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
                fclose($stream);

                throw ValidationException::withMessages([
                    'file' => trans('bank_statements.csv_bad_date', ['row' => $rowNumber]),
                ]);
            }

            if ($parsed->isFuture()) {
                fclose($stream);

                throw ValidationException::withMessages([
                    'file' => trans('bank_statements.csv_future_date', ['row' => $rowNumber]),
                ]);
            }

            $amount = self::parseAmount($amount, $rowNumber);

            // Row ceiling (F12.9): a monthly statement rarely exceeds
            // 2000 lines, and an unbounded file would be parsed entirely
            // into memory and inserted in one import.
            if (count($lines) >= 2000) {
                fclose($stream);

                throw ValidationException::withMessages([
                    'file' => trans('bank_statements.csv_too_many_rows', ['max' => 2000]),
                ]);
            }

            $lines[] = [
                'occurred_on' => $date,
                'reference' => $reference === '' ? null : $reference,
                'description' => $description === '' ? null : $description,
                'amount' => $amount,
            ];
        }

        fclose($stream);

        return $lines;
    }

    private static function parseAmount(string $raw, int $rowNumber): string
    {
        $value = trim($raw);

        $negative = false;
        if (str_starts_with($value, '(') && str_ends_with($value, ')')) {
            $negative = true;
            $value = substr($value, 1, -1);
        }

        $value = ltrim($value, '+');
        $value = str_replace(',', '', $value);

        if (! is_numeric($value)) {
            throw ValidationException::withMessages([
                'file' => trans('bank_statements.csv_bad_amount', ['row' => $rowNumber]),
            ]);
        }

        $decimal = BigDecimal::of($value)->toScale(4);

        return ($negative ? $decimal->negated() : $decimal)->__toString();
    }
}
