<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title>{{ $salesReturn->document_number }} — {{ $business->name }}</title>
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
        <h1>{{ __('sales.sales_return') }} {{ $salesReturn->document_number }}</h1>
        <p>{{ $business->name }}</p>
        <p>{{ __('sales.customer') }}: {{ $salesReturn->customer?->name }}</p>
        @if ($salesReturn->invoice)
            <p>{{ __('sales.linked_invoice') }}: {{ $salesReturn->invoice->document_number }}</p>
        @endif
        @if ($salesReturn->warehouse)
            <p>{{ __('sales.warehouse') }}: {{ $salesReturn->warehouse->name }}</p>
        @endif
        @if ($salesReturn->quarantineWarehouse)
            <p>{{ __('sales.disposition_quarantine') }}: {{ $salesReturn->quarantineWarehouse->name }}</p>
        @endif
        <p>{{ __('sales.return_type') }}: {{ __('sales.return_'.$salesReturn->return_type) }}</p>
        <p>{{ __('sales.disposition') }}: {{ __('sales.disposition_'.$salesReturn->disposition) }}</p>
        <p>{{ __('sales.status') }}: {{ __('sales.'.$salesReturn->status) }}</p>
        <p>{{ __('sales.settlement') }}: {{ __('sales.settlement_'.$salesReturn->settlement) }}</p>
        @if ($salesReturn->reason)
            <p>{{ __('sales.return_reason') }}: {{ $salesReturn->reason }}</p>
        @endif

        <table>
            <thead>
                <tr>
                    <th>{{ __('sales.product') }}</th>
                    <th>{{ __('sales.quantity') }}</th>
                    <th>{{ __('sales.return_value') }}</th>
                    <th>{{ __('sales.tax') }}</th>
                    <th>{{ __('sales.cost') }}</th>
                    <th>{{ __('sales.total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($salesReturn->lines as $line)
                    <tr>
                        <td>
                            {{ (app()->getLocale() === 'en' && $line->product?->name_en ? $line->product->name_en : $line->product?->name_ar) }}
                            @if ($line->variant) — {{ $line->variant->name }} @endif
                            @if ($line->unit) ({{ (app()->getLocale() === 'en' && $line->unit?->name_en ? $line->unit->name_en : $line->unit->name_ar) }}) @endif
                        </td>
                        <td>{{ $line->unit_quantity }}</td>
                        <td>@money($line->value_amount)</td>
                        <td>@money($line->tax_amount)</td>
                        <td>@money($line->cost_amount)</td>
                        <td>@money($line->line_total)</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="totals">
            <p>{{ __('sales.subtotal') }}: @money($salesReturn->subtotal_amount)</p>
            <p>{{ __('sales.tax') }}: @money($salesReturn->tax_amount)</p>
            <p><strong>{{ __('sales.total') }}: @money($salesReturn->total_amount)</strong></p>
            @if ($salesReturn->appliedToInvoice)
                <p>{{ __('sales.applied_to') }}: {{ $salesReturn->appliedToInvoice->document_number }} — @money($salesReturn->applied_amount)</p>
            @endif
            @if ($salesReturn->exchangeInvoice)
                <p>{{ __('sales.exchange_invoice') }}: {{ $salesReturn->exchangeInvoice->document_number }}</p>
            @endif
        </div>

        <div class="no-print">
            <button onclick="window.print()">{{ __('sales.return_print') }}</button>
        </div>
    </body>
</html>
