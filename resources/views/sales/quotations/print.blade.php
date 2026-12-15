<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title>{{ $quotation->document_number }} — {{ $business->name }}</title>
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
        <h1>{{ __('sales.quotation') }} {{ $quotation->document_number }}</h1>
        <p>{{ $business->name }}</p>
        <p>{{ __('sales.customer') }}: {{ $quotation->customer?->name }}</p>
        @if ($quotation->branch)
            <p>{{ __('sales.branch') }}: {{ (app()->getLocale() === 'en' && $quotation->branch?->name_en ? $quotation->branch->name_en : $quotation->branch->name_ar) }}</p>
        @endif
        @if ($quotation->salesperson)
            <p>{{ __('sales.salesperson') }}: {{ $quotation->salesperson->name }}</p>
        @endif
        <p>{{ __('sales.quotation_valid_until') }}: {{ $quotation->valid_until?->format('d/m/Y') ?? '—' }}</p>
        <p>{{ __('sales.quotation_version') }}: {{ $quotation->version }}</p>

        <table>
            <thead>
                <tr>
                    <th>{{ __('sales.product') }}</th>
                    <th>{{ __('sales.quantity') }}</th>
                    <th>{{ __('sales.unit_price') }}</th>
                    <th>{{ __('sales.line_adjustment') }}</th>
                    <th>{{ __('sales.tax') }}</th>
                    <th>{{ __('sales.total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($quotation->lines as $line)
                    <tr>
                        <td>
                            {{ (app()->getLocale() === 'en' && $line->product?->name_en ? $line->product->name_en : $line->product?->name_ar) }}
                            @if ($line->variant) — {{ $line->variant->name }} @endif
                            @if ($line->unit) ({{ (app()->getLocale() === 'en' && $line->unit?->name_en ? $line->unit->name_en : $line->unit->name_ar) }}) @endif
                        </td>
                        <td>{{ $line->unit_quantity }}</td>
                        <td>@money($line->unit_price)</td>
                        <td>
                            @if ((float) $line->discount_amount !== 0.0)
                                {{ (float) $line->discount_amount < 0 ? '+' : '-' }}@money(ltrim((string) $line->discount_amount, '-'))
                                ({{ ($line->adjustment_direction ?? 'discount') === 'addition' ? __('sales.adjustment_addition') : __('sales.adjustment_discount') }})
                            @else
                                —
                            @endif
                        </td>
                        <td>@money($line->tax_amount)</td>
                        <td>@money($line->line_total)</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="totals">
            <p>{{ __('sales.subtotal') }}: @money($quotation->subtotal_amount, $quotation->currency)</p>
            @if ((float) $quotation->discount_amount !== 0.0)
                <p>{{ __('sales.quotation_adjustment') }}: {{ (float) $quotation->discount_amount < 0 ? '+' : '-' }}@money(ltrim((string) $quotation->discount_amount, '-'), $quotation->currency) ({{ ($quotation->invoice_adjustment_direction ?? 'discount') === 'addition' ? __('sales.adjustment_addition') : __('sales.adjustment_discount') }})</p>
            @endif
            <p>{{ __('sales.tax') }}: @money($quotation->tax_amount, $quotation->currency)</p>
            <p><strong>{{ __('sales.total') }}: @money($quotation->total_amount, $quotation->currency)</strong></p>
        </div>

        @if ($quotation->notes)
            <p>{{ __('sales.notes') }}: {{ $quotation->notes }}</p>
        @endif

        @unless($pdf ?? false)
            <div class="no-print">
                <button type="button" onclick="window.print()">{{ __('sales.quotation_print') }}</button>
            </div>
        @endunless
    </body>
</html>
