<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title>{{ __('statements.statement') }} — {{ $statement['party']['name'] }}</title>
        <style>
            body { font-family: sans-serif; margin: 2rem; color: #111; }
            h1 { font-size: 1.5rem; margin-bottom: 0.25rem; }
            table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
            th, td { border: 1px solid #999; padding: 0.4rem; text-align: start; }
            th { background: #eee; }
            .closing { margin-top: 1rem; font-weight: bold; }
        </style>
    </head>
    <body>
        <h1>{{ __('statements.statement') }}</h1>
        <p>{{ $business->name }}</p>
        <p>{{ $statement['party']['name'] }} ({{ $statement['party']['code'] }})</p>
        <p>{{ \Carbon\CarbonImmutable::parse($from)->format('d/m/Y') }} — {{ \Carbon\CarbonImmutable::parse($to)->format('d/m/Y') }}</p>
        <p>{{ __('statements.opening_balance') }}: @money($statement['opening_balance'])</p>

        <table>
            <thead>
                <tr>
                    <th>{{ __('app.date') }}</th>
                    <th>{{ __('statements.document') }}</th>
                    <th>{{ __('app.debit') }}</th>
                    <th>{{ __('app.credit') }}</th>
                    <th>{{ __('statements.running_balance') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($statement['lines'] as $line)
                    <tr>
                        <td>{{ \Carbon\CarbonImmutable::parse($line['date'])->format('d/m/Y') }}</td>
                        <td>
                            {{ $line['number'] ?? __('statements.' . $line['type']) }}
                            @if ($line['number'] && in_array($line['type'], ['document_cancelled', 'refund', 'sales_return', 'payment_reversal'], true))
                                <br>{{ __('statements.' . $line['type']) }}
                            @endif
                        </td>
                        <td>@money($line['debit'])</td>
                        <td>@money($line['credit'])</td>
                        <td>@money($line['running_balance'])</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p class="closing">{{ __('statements.closing_balance') }}: @money($statement['closing_balance'])</p>
    </body>
</html>
