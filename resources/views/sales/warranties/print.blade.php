<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title>{{ $warranty->warranty_number }} — {{ $business->name }}</title>
        <style>
            body { font-family: sans-serif; margin: 2rem; color: #111; }
            h1 { font-size: 1.5rem; margin-bottom: 0.25rem; }
            p { margin: 0.3rem 0; }
            .no-print { margin-top: 1.5rem; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body>
        <h1>{{ __('warranty.title') }} {{ $warranty->warranty_number }}</h1>
        <p>{{ $business->name }}</p>
        <p>{{ __('warranty.customer') }}: {{ $warranty->customer?->name }}</p>
        <p>{{ __('warranty.invoice') }}: {{ $warranty->salesInvoice?->document_number }}</p>
        <p>{{ __('warranty.product') }}: {{ (app()->getLocale() === 'en' && $warranty->product?->name_en ? $warranty->product->name_en : $warranty->product?->name_ar) }}@if ($warranty->variant) — {{ $warranty->variant->name }} @endif</p>
        <p>{{ __('warranty.serial_number') }}: {{ $warranty->serial_number ?? '—' }}</p>
        <p>{{ __('warranty.lot_number') }}: {{ $warranty->lot_number ?? '—' }}</p>
        <p>{{ __('warranty.coverage') }}: {{ $warranty->coverage_start_date->format('d/m/Y') }} — {{ $warranty->coverage_end_date->format('d/m/Y') }}</p>
        @if ($warranty->terms)
            <p>{{ __('warranty.terms') }}: {{ $warranty->terms }}</p>
        @endif
        <p>{{ __('warranty.status') }}: {{ $warranty->isVoided() ? __('warranty.voided_label') : ($warranty->isExpired() ? __('warranty.expired_label') : __('warranty.active')) }}</p>
        <div class="no-print">
            <button onclick="window.print()">{{ __('warranty.print_card') }}</button>
        </div>
    </body>
</html>
