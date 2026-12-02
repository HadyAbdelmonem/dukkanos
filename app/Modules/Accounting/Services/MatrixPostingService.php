<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Accounting\Support\PostingMatrix;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Posts one movement through the matrix (F4.8):
 * the row gives the Dr/Cr roles, the F4.2
 * mappings give the accounts, and the F4.4
 * engine posts the balanced entry. F7 and
 * F8.1 call this seam with their own source.
 */
final class MatrixPostingService
{
    /**
     * @param  string  $amount  The movement amount (> 0).
     */
    public function post(
        Business $business,
        string $movement,
        ?string $method,
        ?string $fromMethod,
        string $amount,
        string $currency,
        string $exchangeRate,
        CarbonImmutable $at,
        string $sourceType,
        int|string $sourceId,
        string $documentNumber,
        User $actor,
        ?int $branchId = null,
    ): JournalEntry {
        PostingMatrix::validate();

        $value = BigDecimal::of($amount);

        if (! $value->isPositive()) {
            throw ValidationException::withMessages([
                'amount' => trans('accounting.matrix_amount_positive'),
            ]);
        }

        $row = PostingMatrix::row($movement, $method);

        if ($row === null) {
            throw ValidationException::withMessages([
                'movement' => trans('accounting.matrix_unknown_movement', ['movement' => $movement]),
            ]);
        }

        if ($row['method_pair']) {
            $debitRole = PostingMatrix::roleForMethod((string) $method);
            $creditRole = PostingMatrix::roleForMethod((string) $fromMethod);

            if ($debitRole === null || $creditRole === null) {
                throw ValidationException::withMessages([
                    'movement' => trans('accounting.matrix_unknown_method'),
                ]);
            }
        } else {
            $debitRole = (string) $row['debit'];
            $creditRole = (string) $row['credit'];
        }

        $debitAccount = AccountMappingResolver::accountFor($business, $debitRole);
        $creditAccount = AccountMappingResolver::accountFor($business, $creditRole);

        if ($debitAccount === null || $creditAccount === null) {
            $missing = $debitAccount === null ? $debitRole : $creditRole;

            throw ValidationException::withMessages([
                'movement' => trans('accounting.opening_unmapped_role', ['role' => $missing]),
            ]);
        }

        $scaled = (string) $value->toScale(4);

        return app(PostingService::class)->post(
            $business,
            $sourceType,
            $sourceId,
            $documentNumber,
            $currency,
            $exchangeRate,
            $at,
            [
                ['gl_account_id' => (int) $debitAccount->getKey(), 'debit' => $scaled, 'credit' => '0'],
                ['gl_account_id' => (int) $creditAccount->getKey(), 'debit' => '0', 'credit' => $scaled],
            ],
            $branchId,
            $actor,
        );
    }

    /**
     * Posts a multi-line journal through the matrix (F5.6): a split
     * payment needs one journal with N debit lines (one per split
     * account) and credit lines (receivables for the allocated part,
     * advances for the unapplied part) — the single-row `post()` cannot
     * express that. Every line names a system-account role (never an
     * account id); the F4.2 mappings resolve them. The lines must
     * balance exactly or the posting is refused.
     *
     * @param  array<int, array{role: string, side: string, amount: string}>  $lines
     */
    public function postMultiLine(
        Business $business,
        array $lines,
        string $currency,
        string $exchangeRate,
        CarbonImmutable $at,
        string $sourceType,
        int|string $sourceId,
        string $documentNumber,
        User $actor,
        ?int $branchId = null,
    ): JournalEntry {
        PostingMatrix::validate();

        if ($lines === []) {
            throw ValidationException::withMessages([
                'lines' => trans('accounting.matrix_lines_empty'),
            ]);
        }

        $debits = BigDecimal::zero();
        $credits = BigDecimal::zero();
        $engineLines = [];

        foreach ($lines as $line) {
            $value = BigDecimal::of($line['amount']);

            if (! $value->isPositive()) {
                throw ValidationException::withMessages([
                    'amount' => trans('accounting.matrix_amount_positive'),
                ]);
            }

            $account = AccountMappingResolver::accountFor($business, $line['role']);

            if ($account === null) {
                throw ValidationException::withMessages([
                    'movement' => trans('accounting.opening_unmapped_role', ['role' => $line['role']]),
                ]);
            }

            $scaled = (string) $value->toScale(4);

            if ($line['side'] === 'debit') {
                $debits = $debits->plus($value);
                $engineLines[] = ['gl_account_id' => (int) $account->getKey(), 'debit' => $scaled, 'credit' => '0'];
            } elseif ($line['side'] === 'credit') {
                $credits = $credits->plus($value);
                $engineLines[] = ['gl_account_id' => (int) $account->getKey(), 'debit' => '0', 'credit' => $scaled];
            } else {
                throw ValidationException::withMessages([
                    'lines' => trans('accounting.matrix_lines_side'),
                ]);
            }
        }

        if ($debits->compareTo($credits) !== 0) {
            throw ValidationException::withMessages([
                'lines' => trans('accounting.matrix_lines_unbalanced'),
            ]);
        }

        return app(PostingService::class)->post(
            $business,
            $sourceType,
            $sourceId,
            $documentNumber,
            $currency,
            $exchangeRate,
            $at,
            $engineLines,
            $branchId,
            $actor,
        );
    }
}
