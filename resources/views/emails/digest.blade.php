<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $subject }}</title>
</head>
<body style="font-family: sans-serif; direction: rtl; text-align: right; color: #111827; background: #f4f7fa; margin: 0; padding: 24px;">
    <div style="max-width: 640px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 24px;">
        <h1 style="font-size: 20px; margin: 0 0 4px;">{{ $subject }}</h1>
        <p style="color: #475569; font-size: 13px; margin: 0 0 16px;">{{ __('digest.sales_basis') }}</p>
        @if ($payload['has_estimates'] ?? false)
        <p style="display: inline-block; background: #fef3c7; color: #92400e; font-size: 13px; font-weight: 600; border-radius: 9999px; padding: 2px 10px; margin: 0 0 16px;">{{ __('estimates.badge') }} — {{ __('estimates.digest_estimates') }}</p>
        @endif

        @php
            $sales = $payload['sales'];
            $collections = $payload['collections'];
            $accounts = collect($payload['accounts'])->filter(fn ($a) => is_string($a['balance']))->values()->all();
            $dueCheques = $payload['due_cheques'];
            $exceptions = $payload['top_exceptions'];
        @endphp

        <table style="width: 100%; border-collapse: collapse; font-size: 15px;">
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0;">{{ __('digest.net_sales') }}</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0; text-align: left;"><strong>@money($sales['net_sales'])</strong> ({{ __('digest.invoices_count', ['count' => $sales['invoice_count']]) }})</td>
            </tr>
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0;">{{ __('digest.collections') }}</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0; text-align: left;"><strong>@money($collections['total'])</strong></td>
            </tr>
            @foreach ($collections['by_method'] as $method)
                <tr>
                    <td style="padding: 6px 0 6px 16px; border-bottom: 1px solid #e2e8f0; color: #475569; font-size: 14px;">— {{ $method['name_ar'] }}</td>
                    <td style="padding: 6px 0; border-bottom: 1px solid #e2e8f0; text-align: left; font-size: 14px;">@money($method['total'])</td>
                </tr>
            @endforeach
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0;">{{ __('digest.expenses') }}</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0; text-align: left;"><strong>@money($payload['expenses'])</strong></td>
            </tr>
            @if (is_string($payload['gross_profit']))
                <tr>
                    <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0;">{{ __('digest.gross_profit') }}</td>
                    <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0; text-align: left;"><strong>@money($payload['gross_profit'])</strong></td>
                </tr>
            @endif
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0;">{{ __('digest.receivables') }}</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0; text-align: left;">@money($payload['receivables'])</td>
            </tr>
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0;">{{ __('digest.payables') }}</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0; text-align: left;">@money($payload['payables'])</td>
            </tr>
            @foreach ($accounts as $account)
                <tr>
                    <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0;">{{ $account['name_ar'] }}</td>
                    <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0; text-align: left;">@money($account['balance'], $account['currency'])</td>
                </tr>
            @endforeach
            @if ((int) $dueCheques['count'] > 0)
                <tr>
                    <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0;">{{ __('digest.due_cheques') }}</td>
                    <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0; text-align: left;">{{ $dueCheques['count'] }} (@money($dueCheques['total']))</td>
                </tr>
            @endif
            @if ((int) $payload['open_alerts'] > 0)
                <tr>
                    <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0;">{{ __('digest.open_alerts') }}</td>
                    <td style="padding: 8px 0; border-bottom: 1px solid #e2e8f0; text-align: left;">{{ $payload['open_alerts'] }}</td>
                </tr>
            @endif
        </table>

        <h2 style="font-size: 16px; margin: 20px 0 8px;">{{ __('digest.top_exceptions') }}</h2>
        @if ($exceptions === [])
            <p style="margin: 0;">{{ __('digest.no_exceptions') }}</p>
        @else
            <ul style="margin: 0; padding-inline-start: 20px;">
                @foreach ($exceptions as $exception)
                    <li>{{ $exception['user'] }} — {{ $exception['score'] }} {{ __('digest.points') }}</li>
                @endforeach
            </ul>
        @endif

        <h2 style="font-size: 16px; margin: 20px 0 8px;">{{ __('digest.whatsapp_text') }}</h2>
        <pre style="background: #f4f7fa; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px; white-space: pre-wrap; font-size: 14px; margin: 0;">{{ $whatsappText }}</pre>
        <p style="color: #475569; font-size: 12px; margin: 8px 0 0;">{{ __('digest.whatsapp_note') }}</p>
    </div>
</body>
</html>
