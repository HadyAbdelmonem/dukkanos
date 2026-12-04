<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title>{{ $invoice->document_number }} — {{ $business->name }}</title>
        <style>
            body { font-family: sans-serif; margin: 2rem; color: #111; }
            h1 { font-size: 1.5rem; margin-bottom: 0.25rem; }
            table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
            th, td { border: 1px solid #999; padding: 0.4rem; text-align: start; }
            th { background: #eee; }
            .totals { margin-top: 1rem; }
            .logo { max-height: 4rem; }
            .footer { margin-top: 2rem; text-align: center; color: #555; }
            .no-print { margin-top: 1.5rem; }
            @media print {
                .no-print { display: none; }
                @page { size: A4; margin: 12mm; }
            }
        </style>
    </head>
    <body>
        @if ($settings->print_logo_path)
            {{-- F12.3: the PDF render passes $pdf = true; mPDF cannot
                 follow a relative URL, so the logo resolves to the
                 absolute public-disk path instead. --}}
            <img class="logo" src="{{ ($pdf ?? false) ? Storage::disk('public')->path($settings->print_logo_path) : Storage::url($settings->print_logo_path) }}" alt="" />
        @endif
        <h1>{{ __('sales.invoice') }} {{ $invoice->document_number }}</h1>
        <p>{{ $business->name }}</p>
        <p>{{ __('sales.status') }}: {{ __('sales.' . $invoice->status) }}</p>
        <p>{{ __('app.date') }}: {{ $invoice->created_at->toDateString() }}</p>
        @if ($invoice->branch)
            <p>{{ __('sales.branch') }}: {{ $invoice->branch->name_ar }}</p>
        @endif
        <p>{{ __('sales.customer') }}: {{ $invoice->customer?->name ?? '—' }}</p>
        @if ($invoice->salesperson)
            <p>{{ __('sales.salesperson') }}: {{ $invoice->salesperson->name }}</p>
        @endif

        <table>
            <thead>
                <tr>
                    <th>{{ __('sales.product') }}</th>
                    <th>{{ __('sales.quantity') }}</th>
                    <th>{{ __('sales.unit_price') }}</th>
                    <th>{{ __('sales.discount') }}</th>
                    <th>{{ __('sales.tax') }}</th>
                    <th>{{ __('sales.total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($invoice->lines as $line)
                    <tr>
                        <td>
                            {{ $line->product?->name_ar }}
                            @if ($line->variant) — {{ $line->variant->name }} @endif
                            @if ($line->unit) ({{ $line->unit->name_ar }}) @endif
                        </td>
                        <td>{{ $line->unit_quantity }}</td>
                        <td>{{ $line->unit_price }}</td>
                        <td>{{ $line->discount_amount }}</td>
                        <td>{{ $line->tax_amount }}</td>
                        <td>{{ $line->line_total }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="totals">
            <p>{{ __('sales.subtotal') }}: {{ $invoice->subtotal_amount }} {{ $invoice->currency }}</p>
            <p>{{ __('sales.discount') }}: {{ $invoice->discount_amount }} {{ $invoice->currency }}</p>
            <p>{{ __('sales.tax') }}: {{ $invoice->tax_amount }} {{ $invoice->currency }}</p>
            <p><strong>{{ __('sales.total') }}: {{ $invoice->total_amount }} {{ $invoice->currency }}</strong></p>
            <p>{{ __('sales.paid') }}: {{ $allocatedAmount }} {{ $invoice->currency }}</p>
            <p>{{ __('sales.outstanding') }}: {{ $outstandingAmount }} {{ $invoice->currency }}</p>
        </div>

        @if ($payments->isNotEmpty())
            <h2>{{ __('sales.payments') }}</h2>
            <table>
                <thead>
                    <tr>
                        <th>{{ __('sales.payment_method') }}</th>
                        <th>{{ __('sales.destination_account') }}</th>
                        <th>{{ __('sales.amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($payments as $payment)
                        @foreach ($payment->splits as $split)
                            <tr>
                                <td>{{ $split->method?->name_ar ?? '—' }}</td>
                                <td>
                                    {{ $split->account?->name_ar ?? '—' }}
                                    @if ($split->account?->masked_identifier)
                                        — {{ $split->account->masked_identifier }}
                                    @endif
                                </td>
                                <td>{{ $split->amount }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($invoice->notes)
            <p>{{ __('sales.notes') }}: {{ $invoice->notes }}</p>
        @endif

        @if ($settings->print_footer_text)
            <p class="footer">{{ $settings->print_footer_text }}</p>
        @endif

        @unless($pdf ?? false)
            <div class="no-print">
                <button type="button" onclick="window.print()">{{ __('sales.invoice_print') }}</button>
            </div>
        @endunless
    </body>
</html>
