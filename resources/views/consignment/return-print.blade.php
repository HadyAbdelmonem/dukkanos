<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title>{{ $return->document_number }} — {{ $business->name }}</title>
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
        <h1>{{ __('consignment.return_document') }} {{ $return->document_number }}</h1>
        <p>{{ $business->name }}</p>
        <p>{{ __('consignment.supplier') }}: {{ $return->supplier?->name }}</p>
        <p>{{ __('consignment.warehouse') }}: {{ $return->warehouse?->name }}</p>
        <p>{{ __('consignment.date') }}: {{ $return->created_at?->toDateString() }}</p>
        <p>{{ __('consignment.status') }}: {{ __('consignment.'.$return->status) }}</p>

        <table>
            <thead>
                <tr>
                    <th>{{ __('consignment.product') }}</th>
                    <th>{{ __('consignment.quantity') }}</th>
                    <th>{{ __('consignment.agreed_unit_cost') }}</th>
                    <th>{{ __('consignment.line_total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($return->lines as $line)
                    <tr>
                        <td>
                            {{ $line->lot?->product?->name_ar }}
                            @if ($line->lot?->product?->sku) ({{ $line->lot->product->sku }}) @endif
                        </td>
                        <td>{{ $line->quantity }}</td>
                        <td>{{ $line->lot?->agreed_unit_cost }}</td>
                        <td>{{ number_format((float) $line->quantity * (float) $line->lot?->agreed_unit_cost, 4) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="totals">
            <p><strong>{{ __('consignment.total_value') }}: {{ $totalValue }}</strong></p>
        </div>

        @if ($return->reason)
            <p>{{ __('consignment.reason') }}: {{ $return->reason }}</p>
        @endif

        <div class="no-print">
            <button type="button" onclick="window.print()">{{ __('consignment.print') }}</button>
        </div>
    </body>
</html>
