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
        <h1>{{ __('purchasing.order') }} {{ $order->document_number }}</h1>
        <p>{{ $business->name }}</p>
        <p>{{ __('purchasing.supplier') }}: {{ $order->supplier?->name }}
            @if ($order->supplier?->phone) — {{ $order->supplier->phone }} @endif
        </p>
        @if ($order->warehouse)
            <p>{{ __('purchasing.warehouse') }}: {{ $order->warehouse->name }}</p>
        @endif
        @if ($order->branch)
            <p>{{ __('purchasing.branch') }}: {{ (app()->getLocale() === 'en' && $order->branch?->name_en ? $order->branch->name_en : $order->branch->name_ar) }}</p>
        @endif
        <p>{{ __('purchasing.order_date') }}: {{ $order->created_at?->format('d/m/Y') }}</p>
        @if ($order->expected_delivery_date)
            <p>{{ __('purchasing.expected_delivery_date') }}: {{ $order->expected_delivery_date->format('d/m/Y') }}</p>
        @endif
        @if ($order->payment_terms)
            <p>{{ __('purchasing.payment_terms') }}: {{ $order->payment_terms }}</p>
        @endif
        <p>{{ __('purchasing.status') }}: {{ __('purchasing.'.$order->status) }}</p>

        <table>
            <thead>
                <tr>
                    <th>{{ __('purchasing.product') }}</th>
                    <th>{{ __('purchasing.unit') }}</th>
                    <th>{{ __('purchasing.quantity') }}</th>
                    <th>{{ __('purchasing.received_quantity') }}</th>
                    <th>{{ __('purchasing.remaining_quantity') }}</th>
                    <th>{{ __('purchasing.unit_cost') }}</th>
                    <th>{{ __('purchasing.line_total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->lines as $line)
                    <tr>
                        <td>
                            {{ (app()->getLocale() === 'en' && $line->product?->name_en ? $line->product->name_en : $line->product?->name_ar) }}
                            @if ($line->product?->sku) ({{ $line->product->sku }}) @endif
                            @if ($line->variant) — {{ $line->variant->name }} @endif
                        </td>
                        <td>{{ (app()->getLocale() === 'en' && $line->unit?->name_en ? $line->unit->name_en : $line->unit?->name_ar) }}</td>
                        <td>{{ $line->unit_quantity }}</td>
                        <td>{{ $lineProgress[$line->id]['received_quantity'] ?? '0.000' }}</td>
                        <td>{{ $lineProgress[$line->id]['remaining_quantity'] ?? $line->unit_quantity }}</td>
                        <td>@money($line->unit_cost)</td>
                        <td>@money((float) $line->unit_quantity * (float) $line->unit_cost)</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="totals">
            <p><strong>{{ __('purchasing.total_amount') }}: @money($totalAmount, $order->currency)</strong></p>
            <p>{{ __('purchasing.order_totals_note') }}</p>
        </div>

        @if ($order->notes)
            <p>{{ __('purchasing.notes') }}: {{ $order->notes }}</p>
        @endif

        <div class="no-print">
            <button type="button" onclick="window.print()">{{ __('purchasing.order_print') }}</button>
        </div>
    </body>
</html>
