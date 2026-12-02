<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * Posts the opening balances (F4.6, E4.6): one
 * balanced entry through the engine. The
 * categories are totals — per-party detail
 * arrives with F5, per-product stock with F6.
 *
 * Fixed categories resolve through the F4.2
 * mappings; "other" balances are explicit
 * lines the user attaches to any account.
 * The balancing plug is Opening Balance Equity
 * (role `opening_balance_equity`, 3300): the
 * difference between the debit and credit
 * totals goes there. Re-running with the same
 * balances returns the original entry (the
 * engine's idempotency); a different payload
 * conflicts. Correction = reverse (F4.5) and
 * post a new manual journal.
 */
final class PostOpeningBalancesAction extends Action
{
    /**
     * Fixed categories: form key => system role.
     *
     * @var array<string, string>
     */
    private const DEBIT_ROLES = [
        'cash' => 'cash',
        'bank' => 'bank',
        'e_wallet' => 'e_wallet',
        'receivables' => 'receivables',
        'inventory' => 'inventory',
    ];

    /**
     * @var array<string, string>
     */
    private const CREDIT_ROLES = [
        'payables' => 'payables',
    ];

    // $args: Business, CarbonImmutable $at,
    // array<string,string> $balances (category
    // key => amount >= 0), array<int,
    // array{gl_account_id: int, side: string,
    // amount: string}> $otherLines, User $actor.
    protected function handle(mixed ...$args): JournalEntry
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $at, $balances, $otherLines, $actor] = $args;
        $businessId = (int) $business->getKey();

        $debitTotal = BigDecimal::zero();
        $creditTotal = BigDecimal::zero();
        $lines = [];

        foreach (self::DEBIT_ROLES as $key => $role) {
            $amount = $this->amount($balances[$key] ?? '0');
            $debitTotal = $debitTotal->plus($amount);

            if ($amount->isPositive()) {
                $lines[] = $this->mappedLine($business, $role, $amount, 'debit');
            }
        }

        foreach (self::CREDIT_ROLES as $key => $role) {
            $amount = $this->amount($balances[$key] ?? '0');
            $creditTotal = $creditTotal->plus($amount);

            if ($amount->isPositive()) {
                $lines[] = $this->mappedLine($business, $role, $amount, 'credit');
            }
        }

        foreach ($otherLines as $other) {
            $amount = $this->amount((string) ($other['amount'] ?? '0'));

            if ($amount->isZero()) {
                continue;
            }

            if ($other['side'] === 'debit') {
                $debitTotal = $debitTotal->plus($amount);
            } else {
                $creditTotal = $creditTotal->plus($amount);
            }

            $lines[] = [
                'gl_account_id' => (int) $other['gl_account_id'],
                'debit' => $other['side'] === 'debit' ? (string) $amount : '0',
                'credit' => $other['side'] === 'credit' ? (string) $amount : '0',
            ];
        }

        if ($debitTotal->isZero() && $creditTotal->isZero()) {
            throw ValidationException::withMessages([
                'balances' => trans('accounting.opening_empty'),
            ]);
        }

        // The plug: the difference goes to Opening
        // Balance Equity so the entry balances.
        $difference = $debitTotal->minus($creditTotal);

        if ($difference->isPositive()) {
            $lines[] = $this->mappedLine($business, 'opening_balance_equity', $difference, 'credit');
        } elseif ($difference->isNegative()) {
            $lines[] = $this->mappedLine($business, 'opening_balance_equity', $difference->abs(), 'debit');
        }

        $currency = $this->currency($business);

        // A re-run must not consume a fresh OB
        // number: the existing entry's document
        // number is reused, and the engine decides
        // (same balances → the original entry;
        // different balances → conflict).
        $existing = JournalEntry::query()
            ->where('business_id', $businessId)
            ->where('source_type', 'opening_balances')
            ->where('source_id', $businessId)
            ->first();

        if ($existing !== null) {
            $documentNumber = $existing->document_number;
        } else {
            [$number] = app(DocumentNumberService::class)->nextRaw(
                $businessId, null, 'opening_balances', 'OB-', 4,
            );
            $documentNumber = 'OB-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
        }

        return app(PostingService::class)->post(
            $business,
            'opening_balances',
            $businessId,
            $documentNumber,
            $currency,
            '1',
            $at,
            $lines,
            null,
            $actor,
        );
    }

    private function amount(string $raw): BigDecimal
    {
        $amount = BigDecimal::of($raw)->toScale(4, RoundingMode::HalfUp);

        if ($amount->isNegative()) {
            throw ValidationException::withMessages([
                'balances' => trans('accounting.opening_negative'),
            ]);
        }

        return $amount;
    }

    /**
     * @return array{gl_account_id: int, debit: string, credit: string}
     */
    private function mappedLine(Business $business, string $role, BigDecimal $amount, string $side): array
    {
        $account = AccountMappingResolver::accountFor($business, $role);

        if ($account === null) {
            throw ValidationException::withMessages([
                'balances' => trans('accounting.opening_unmapped_role', ['role' => $role]),
            ]);
        }

        return [
            'gl_account_id' => (int) $account->getKey(),
            'debit' => $side === 'debit' ? (string) $amount : '0',
            'credit' => $side === 'credit' ? (string) $amount : '0',
        ];
    }

    private function currency(Business $business): string
    {
        /** @var BusinessSettings|null $settings */
        $settings = BusinessSettings::query()
            ->where('business_id', $business->getKey())
            ->first();

        return $settings->currency;
    }
}
