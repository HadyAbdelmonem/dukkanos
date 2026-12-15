{{--
    Report export PDF (F10.4): the same columns/rows/totals as the
    on-screen report, rendered by mPDF. RTL, XB Riyaz (vendored
    OFL font under resources/fonts, registered in
    ReportExportService with useOTL so Arabic joins correctly).
    The font-family name below must match the mPDF fontdata key.
    Numbers stay Latin digits.
--}}
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        body {
            font-family: 'xbriyaz', sans-serif;
            direction: rtl;
            font-size: 11px;
            color: #0f172a;
        }
        h1 { font-size: 16px; margin: 0 0 4px; }
        .meta { font-size: 10px; color: #475569; margin: 0 0 12px; }
        .note { font-size: 10px; color: #475569; margin: 0 0 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #94a3b8; padding: 4px 6px; text-align: right; }
        thead th { background: #e2e8f0; font-weight: bold; }
        tfoot td { background: #f1f5f9; font-weight: bold; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p class="meta">{{ $businessName }} · {{ $period }} · {{ $currency }} · {{ $basisLabel }}</p>
    @if ($note)
        <p class="note">{{ $note }}</p>
    @endif
    <table>
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th>{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    @foreach ($columns as $column)
                        <td>{{ \App\Shared\Dates\DisplayDate::cell($row[$column['key']] ?? '') }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
        @if ($totals !== [])
            <tfoot>
                <tr>
                    @foreach ($totals as $cell)
                        <td>{{ \App\Shared\Dates\DisplayDate::cell($cell) }}</td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>
</body>
</html>
