<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
</head>
<body style="font-family: Tahoma, Arial, sans-serif; direction: rtl; text-align: right; color: #1e293b;">
    <h2 style="font-size: 18px; margin: 0 0 12px;">{{ $heading }}</h2>
    <table cellpadding="6" cellspacing="0" border="0" style="font-size: 14px;">
        @foreach ($lines as $label => $value)
            <tr>
                <td style="font-weight: bold; vertical-align: top; white-space: nowrap;">{{ $label }}</td>
                <td style="vertical-align: top; white-space: pre-line;">{{ $value }}</td>
            </tr>
        @endforeach
    </table>
</body>
</html>
