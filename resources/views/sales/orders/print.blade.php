<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title>{{ $order->document_number }} — {{ $business->name }}</title>
        <style>
            body { font-family: sans-serif; margin: 2rem; color: #111; }
            h1 { font-size: 1.5rem; margin-bottom: 0.25rem; }
            table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
            th, td { border: 1px solid #999; padding: 0.4rem; text-align: start; }
            th { background: #eee; }
            .totals { margin-top: 1rem; }
            .no-print { margin-top: 1.5rem; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body>
        <h1>{{ __('sales.order') }} {{ $order->document_number }}</h1>
        <p>{{ $business->name }}</p>
        <p>{{ __('sales.customer') }}: {{ $order->customer?->name }}</p>
        @if ($order->branch)
            <p>{{ __('sales.branch') }}: {{ (app()->getLocale() === 'en' && $order->branch?->name_en ? $order->branch->name_en : $order->branch->name_ar) }}</p>
        @endif
        @if ($order->salesperson)
            <p>{{ __('sales.salesperson') }}: {{ $order->salesperson->name }}</p>
        @endif
        @if ($order->warehouse)
            <p>{{ __('sales.warehouse') }}: {{ $order->warehouse->name }}</p>
        @endif
        <p>{{ __('sales.status') }}: {{ __('sales.'.$order->status) }}</p>

        <table>
            <thead>
                <tr>
                    <th>{{ __('sales.product') }}</th>
                    <th>{{ __('sales.quantity') }}</th>
                    <th>{{ __('sales.fulfilled') }}</th>
                    <th>{{ __('sales.unit_price') }}</th>
                    <th>{{ __('sales.tax') }}</th>
                    <th>{{ __('sales.total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->lines as $line)
                    <tr>
                        <td>
                            {{ (app()->getLocale() === 'en' && $line->product?->name_en ? $line->product->name_en : $line->product?->name_ar) }}
                            @if ($line->variant) — {{ $line->variant->name }} @endif
                            @if ($line->unit) ({{ (app()->getLocale() === 'en' && $line->unit?->name_en ? $line->unit->name_en : $line->unit->name_ar) }}) @endif
                            @if ($line->awaiting_arrival) — {{ __('sales.awaiting_arrival') }} @endif
                        </td>
                        <td>{{ $line->unit_quantity }}</td>
                        <td>{{ $line->fulfilled_quantity }}</td>
                        <td>@money($line->unit_price)</td>
                        <td>@money($line->tax_amount)</td>
                        <td>@money($line->line_total)</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="totals">
            <p>{{ __('sales.subtotal') }}: @money($order->subtotal_amount, $order->currency)</p>
            <p>{{ __('sales.tax') }}: @money($order->tax_amount, $order->currency)</p>
            <p><strong>{{ __('sales.total') }}: @money($order->total_amount, $order->currency)</strong></p>
        </div>

        @if ($order->deposits->isNotEmpty())
            <table>
                <thead>
                    <tr>
                        <th>{{ __('sales.payment') }}</th>
                        <th>{{ __('sales.amount') }}</th>
                        <th>{{ __('sales.deposit_applied') }}</th>
                        <th>{{ __('sales.deposit_refunded') }}</th>
                        <th>{{ __('sales.deposit_forfeited') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->deposits as $deposit)
                        <tr>
                            <td>{{ $deposit->payment?->document_number }}</td>
                            <td>@money($deposit->payment?->total_amount)</td>
                            <td>@money($deposit->applied_amount)</td>
                            <td>@money($deposit->refunded_amount)</td>
                            <td>@money($deposit->forfeited_amount)</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($order->notes)
            <p>{{ __('sales.notes') }}: {{ $order->notes }}</p>
        @endif

        @unless ($pdf ?? false)
            <div class="no-print">
                <button type="button" onclick="window.print()">{{ __('sales.order_print') }}</button>
            </div>
        @endunless
    </body>
</html>
