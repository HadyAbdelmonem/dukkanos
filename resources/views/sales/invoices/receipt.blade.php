<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title>{{ $invoice->document_number }} — {{ $business->name }}</title>
        <style>
            @page { size: 80mm auto; margin: 0; }
            body { font-family: 'IBM Plex Sans Arabic', 'IBM Plex Sans', Tahoma, Arial, sans-serif; width: 80mm; margin: 0 auto; padding: 2mm 3mm; color: #111; font-size: 12px; }
            h1 { font-size: 1.1rem; margin: 0.25rem 0; text-align: center; }
            p { margin: 0.15rem 0; }
            .center { text-align: center; }
            .row { display: flex; justify-content: space-between; break-inside: avoid; }
            hr { border: none; border-top: 1px dashed #999; margin: 0.4rem 0; }
            .footer { margin-top: 0.6rem; text-align: center; }
            .cancelled { text-align: center; font-weight: bold; border: 1px solid #111; padding: 0.2rem; margin: 0.4rem 0; }
            .no-print { margin-top: 1rem; text-align: center; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body>
        <h1>{{ $business->name }}</h1>
        <p class="center">{{ __('sales.invoice') }} {{ $invoice->document_number }}</p>
        <p class="center">{{ $invoice->created_at->setTimezone($settings->timezone ?? 'Africa/Cairo')->format('d/m/Y H:i') }}</p>
        @if ($invoice->branch)
            <p class="center">{{ (app()->getLocale() === 'en' && $invoice->branch?->name_en ? $invoice->branch->name_en : $invoice->branch->name_ar) }}</p>
        @endif
        @if ($invoice->salesperson)
            <p class="center">{{ __('sales.salesperson') }}: {{ $invoice->salesperson->name }}</p>
        @endif

        @if ($invoice->isCancelled())
            <p class="cancelled">{{ __('sales.cancelled') }}</p>
        @endif

        <hr />

        @foreach ($invoice->lines as $line)
            <p>{{ (app()->getLocale() === 'en' && $line->product?->name_en ? $line->product->name_en : $line->product?->name_ar) }}</p>
            <p class="row"><span>{{ rtrim(rtrim(number_format((float) $line->unit_quantity, 4, '.', ''), '0'), '.') }} × @money($line->unit_price)</span><span>@money($line->line_total)</span></p>
        @endforeach

        <hr />

        <p class="row"><span>{{ __('sales.subtotal') }}</span><span>@money($invoice->subtotal_amount, $invoice->currency)</span></p>
        <p class="row"><span>{{ __('sales.discount') }}</span><span>@money($invoice->discount_amount, $invoice->currency)</span></p>
        <p class="row"><span>{{ __('sales.tax') }}</span><span>@money($invoice->tax_amount, $invoice->currency)</span></p>
        <p class="row"><strong>{{ __('sales.total') }}</strong><strong>@money($invoice->total_amount, $invoice->currency)</strong></p>

        @if ($payments->isNotEmpty())
            <hr />
            @foreach ($payments as $payment)
                @foreach ($payment->splits as $split)
                    <p class="row">
                        <span>
                            {{ (app()->getLocale() === 'en' && $split->method?->name_en ? $split->method->name_en : $split->method?->name_ar) ?? '—' }}
                            @if ($split->account)
                                — {{ (app()->getLocale() === 'en' && $split->account?->name_en ? $split->account->name_en : $split->account->name_ar) }}
                                @if ($split->account->masked_identifier)
                                    {{ $split->account->masked_identifier }}
                                @endif
                            @endif
                        </span>
                        <span>@money($split->amount)</span>
                    </p>
                @endforeach
            @endforeach
            <p class="row"><span>{{ __('sales.paid') }}</span><span>@money($allocatedAmount, $invoice->currency)</span></p>
            @if (bccomp((string) $invoice->change_due, '0', 4) > 0)
                <p class="row"><span>{{ __('sales.change_due') }}</span><span>@money($invoice->change_due, $invoice->currency)</span></p>
            @endif
            @if (bccomp((string) $outstandingAmount, '0', 4) > 0)
                <p class="row"><span>{{ __('sales.outstanding') }}</span><span>@money($outstandingAmount, $invoice->currency)</span></p>
            @endif
        @endif

        @if ($settings->print_footer_text)
            <p class="footer">{{ $settings->print_footer_text }}</p>
        @endif

        <div class="no-print">
            <button type="button" onclick="window.print()">{{ __('sales.receipt_print') }}</button>
        </div>
    </body>
</html>
