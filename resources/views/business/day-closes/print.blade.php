<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title>{{ __('day_close.title') }} {{ $close->date->format('d/m/Y') }} — {{ $business->name }}</title>
        <style>
            body { font-family: sans-serif; margin: 2rem; color: #111; }
            h1 { font-size: 1.5rem; margin-bottom: 0.25rem; }
            h2 { font-size: 1.1rem; margin-top: 1.5rem; }
            table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
            th, td { border: 1px solid #999; padding: 0.4rem; text-align: start; }
            th { background: #eee; }
            .variance { color: #b91c1c; font-weight: bold; }
            .no-print { margin-top: 1.5rem; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body>
        <h1>{{ __('day_close.title') }} — {{ $close->date->format('d/m/Y') }}</h1>
        <p>{{ $business->name }}</p>
        <p>{{ __('day_close.status') }}: {{ __('day_close.'.$close->status) }}</p>
        @if ($close->lockedBy)
            <p>{{ __('day_close.locked_by') }}: {{ $close->lockedBy->name }} — {{ $close->locked_at?->format('d/m/Y H:i') }}</p>
        @endif
        @if ($close->note)
            <p>{{ __('day_close.note') }}: {{ $close->note }}</p>
        @endif
        <p><small>{{ __('day_close.transfers_note') }}</small></p>

        @foreach ($lines as $line)
            <h2>{{ (app()->getLocale() === 'en' && $line->cashAccount?->name_en ? $line->cashAccount->name_en : $line->cashAccount?->name_ar) ?? $line->cashAccount?->name_en ?? $line->cash_account_id }} ({{ $line->cashAccount?->currency }})</h2>
            <table>
                <thead>
                    <tr>
                        <th>{{ __('day_close.account') }}</th>
                        <th>{{ __('day_close.opening_balance') }}</th>
                        <th>{{ __('day_close.expected_close') }}</th>
                        <th>{{ __('day_close.actual_close') }}</th>
                        <th>{{ __('day_close.variance') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>{{ (app()->getLocale() === 'en' && $line->cashAccount?->name_en ? $line->cashAccount->name_en : $line->cashAccount?->name_ar) ?? $line->cash_account_id }}</td>
                        <td>@money($line->opening_balance)</td>
                        <td>@money($line->expected_close)</td>
                        <td>@if ($line->actual_close !== null) @money($line->actual_close) @else {{ __('day_close.unmeasured') }} @endif</td>
                        <td class="{{ $line->variance !== null && $line->variance !== '0.0000' ? 'variance' : '' }}">@money($line->variance)</td>
                    </tr>
                </tbody>
            </table>
            <table>
                <thead>
                    <tr>
                        <th>{{ __('day_close.category') }}</th>
                        <th>{{ __('day_close.total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ((array) $line->categories as $category => $total)
                        @if ($total !== '0.0000')
                            <tr>
                                <td>{{ __('day_close.category_'.$category) }}</td>
                                <td>@money($total)</td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        @endforeach

        <div class="no-print">
            <button type="button" onclick="window.print()">{{ __('day_close.print') }}</button>
        </div>
    </body>
</html>
