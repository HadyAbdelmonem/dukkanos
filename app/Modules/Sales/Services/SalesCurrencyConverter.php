<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Fx\Support\Currencies;
use App\Modules\Fx\Support\CurrencyConverter;
use App\Modules\Sales\Models\SalesInvoice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * The sales-side currency conversion (F14.6). The price list
 * is base currency and `SalesPricingService::compute` works in
 * base, so a foreign draft converts twice: the incoming
 * invoice discount (in the invoice currency) to base before
 * compute, and the computed lines + totals back to the invoice
 * currency after compute. The rate is frozen on the draft.
 */
final class SalesCurrencyConverter
{
    /**
     * Resolve the draft's currency + rate (the F14.2 rule):
     * base by default; a foreign currency needs a supported
     * code and a rate in force today (or an explicit rate).
     * A foreign currency with no rate in force is refused —
     * never a silent 1.
     *
     * @return array{currency: string, exchange_rate: string}
     */
    public function resolveRate(Business $business, ?string $currency, ?string $explicitRate): array
    {
        $resolved = strtoupper($currency ?? '');
        $baseCurrency = strtoupper($business->settings !== null && $business->settings->currency !== ''
            ? $business->settings->currency
            : 'EGP');

        if ($resolved === '') {
            $resolved = $baseCurrency;
        }

        if (! Currencies::isSupported($resolved)) {
            throw ValidationException::withMessages([
                'currency' => trans('fx.unsupported_currency', ['currency' => $resolved]),
            ]);
        }

        $rate = $explicitRate !== null
            ? (string) BigDecimal::of($explicitRate)->toScale(8, RoundingMode::HalfUp)
            : (string) app(CurrencyConverter::class)->rateFor($business, $resolved, CarbonImmutable::today())->toScale(8, RoundingMode::HalfUp);

        return ['currency' => $resolved, 'exchange_rate' => $rate];
    }

    /**
     * Resolve the rate for a draft edit (the F14.2 update rule):
     * an explicit rate wins; else a currency change follows the
     * rate in force today; else the stored rate stays — the
     * document retains the rate used.
     *
     * @return array{currency: string, exchange_rate: string}
     */
    public function resolveRateForUpdate(Business $business, SalesInvoice $invoice, ?string $currency, ?string $explicitRate): array
    {
        $resolved = $currency !== null && $currency !== ''
            ? strtoupper($currency)
            : (string) $invoice->currency;

        if (! Currencies::isSupported($resolved)) {
            throw ValidationException::withMessages([
                'currency' => trans('fx.unsupported_currency', ['currency' => $resolved]),
            ]);
        }

        if ($explicitRate !== null) {
            $rate = (string) BigDecimal::of($explicitRate)->toScale(8, RoundingMode::HalfUp);
        } elseif ($resolved !== (string) $invoice->currency) {
            $rate = (string) app(CurrencyConverter::class)->rateFor($business, $resolved, CarbonImmutable::today())->toScale(8, RoundingMode::HalfUp);
        } else {
            $rate = (string) $invoice->exchange_rate;
        }

        return ['currency' => $resolved, 'exchange_rate' => $rate];
    }

    public function toBase(string $foreignAmount, string $rate): string
    {
        return (string) BigDecimal::of($foreignAmount)
            ->multipliedBy(BigDecimal::of($rate))
            ->toScale(4, RoundingMode::HalfUp);
    }

    /** A base amount into the invoice currency (÷ rate, HalfUp 4). */
    public function fromBase(string $baseAmount, string $rate): string
    {
        return (string) BigDecimal::of($baseAmount)
            ->dividedBy(BigDecimal::of($rate), 4, RoundingMode::HalfUp);
    }

    /**
     * Convert a `SalesPricingService::compute` result to the
     * invoice currency: every money field of every line, and
     * the totals re-summed from the converted lines so the
     * invoice stays internally consistent.
     *
     * @param  array{lines: list<array<string, mixed>>, gross_total: string, line_discount_total: string, invoice_discount_total: string, net_total: string, tax_total: string, total: string}  $computed
     * @return array{lines: list<array<string, mixed>>, gross_total: string, line_discount_total: string, invoice_discount_total: string, net_total: string, tax_total: string, total: string}
     */
    public function convertComputed(array $computed, string $rate): array
    {
        $netTotal = BigDecimal::zero();
        $taxTotal = BigDecimal::zero();
        $total = BigDecimal::zero();

        foreach ($computed['lines'] as $index => $line) {
            foreach (['unit_price', 'gross', 'line_discount', 'allocated_invoice_discount', 'net', 'tax', 'line_total'] as $field) {
                $computed['lines'][$index][$field] = $this->fromBase((string) $line[$field], $rate);
            }

            $netTotal = $netTotal->plus(BigDecimal::of($computed['lines'][$index]['net']));
            $taxTotal = $taxTotal->plus(BigDecimal::of($computed['lines'][$index]['tax']));
            $total = $total->plus(BigDecimal::of($computed['lines'][$index]['line_total']));
        }

        $computed['invoice_discount_total'] = $this->fromBase((string) $computed['invoice_discount_total'], $rate);
        $computed['gross_total'] = $this->fromBase((string) $computed['gross_total'], $rate);
        $computed['line_discount_total'] = $this->fromBase((string) $computed['line_discount_total'], $rate);
        $computed['net_total'] = (string) $netTotal->toScale(4, RoundingMode::HalfUp);
        $computed['tax_total'] = (string) $taxTotal->toScale(4, RoundingMode::HalfUp);
        $computed['total'] = (string) $total->toScale(4, RoundingMode::HalfUp);

        return $computed;
    }
}
