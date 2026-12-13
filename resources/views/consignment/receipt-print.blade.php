<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title>{{ $receipt->document_number }} — {{ $business->name }}</title>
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
        <h1>{{ __('consignment.receipt_document') }} {{ $receipt->document_number }}</h1>
        <p>{{ $business->name }}</p>
        <p>{{ __('consignment.supplier') }}: {{ $receipt->supplier?->name }}</p>
        <p>{{ __('consignment.warehouse') }}: {{ $receipt->warehouse?->name }}</p>
        <p>{{ __('consignment.date') }}: {{ $receipt->created_at?->format('d/m/Y') }}</p>
        <p>{{ __('consignment.status') }}: {{ __('consignment.'.$receipt->status) }}</p>

        <table>
            <thead>
                <tr>
                    <th>{{ __('consignment.product') }}</th>
                    <th>{{ __('consignment.quantity') }}</th>
                    <th>{{ __('consignment.agreed_unit_cost') }}</th>
                    <th>{{ __('consignment.line_total') }}</th>
                    <th>{{ __('consignment.quantity_remaining') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($receipt->lines as $line)
                    <tr>
                        <td>
                            {{ (app()->getLocale() === 'en' && $line->product?->name_en ? $line->product->name_en : $line->product?->name_ar) }}
                            @if ($line->product?->sku) ({{ $line->product->sku }}) @endif
                        </td>
                        <td>{{ $line->quantity }}</td>
                        <td>@money($line->agreed_unit_cost)</td>
                        <td>@money((float) $line->quantity * (float) $line->agreed_unit_cost)</td>
                        <td>{{ $line->quantity_remaining }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="totals">
            <p><strong>{{ __('consignment.total_value') }}: @money($totalValue)</strong></p>
        </div>

        @if ($receipt->notes)
            <p>{{ __('consignment.notes') }}: {{ $receipt->notes }}</p>
        @endif

        <div class="no-print">
            <button type="button" onclick="window.print()">{{ __('consignment.print') }}</button>
        </div>
    </body>
</html>
