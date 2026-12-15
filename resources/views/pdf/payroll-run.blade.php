<!DOCTYPE html>
<html lang="ar" dir="rtl">
    <head>
        <meta charset="utf-8" />
        <title>مسير مرتبات {{ $run->period }} — {{ $business->name }}</title>
        <style>
            @page { margin: 12mm 10mm; }
            body { font-family: sans-serif; color: #111; font-size: 11px; }
            h1 { font-size: 17px; margin: 0 0 2px; }
            .muted { color: #555; font-size: 10px; }
            .head { border-bottom: 1px solid #ccc; padding-bottom: 8px; margin-bottom: 10px; }
            table { width: 100%; border-collapse: collapse; }
            th, td { border: 1px solid #d5d5d5; padding: 4px 6px; text-align: right; }
            th { background: #f2f4f7; }
            tr.total td { font-weight: bold; background: #f7f9fc; }
            .foot { margin-top: 12px; color: #555; font-size: 9px; border-top: 1px solid #ddd; padding-top: 6px; }
        </style>
    </head>
    <body>
        <div class="head">
            <h1>{{ $business->name }}</h1>
            <div class="muted">مسير مرتبات {{ $run->period }} — {{ $run->status === 'closed' ? 'مغلق' : 'مسودة' }} — {{ $run->employees_count }} موظف</div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>الموظف</th>
                    <th>الأساسي</th>
                    <th>مكافآت</th>
                    <th>غياب (أيام)</th>
                    <th>سلف وخصومات</th>
                    <th>تأمينات</th>
                    <th>ضريبة</th>
                    <th>الصافي</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($payslips as $slip)
                    <tr>
                        <td>{{ $slip->employee?->name }} ({{ $slip->employee?->code }})</td>
                        <td>{{ $money($slip->basic) }}</td>
                        <td>{{ $money($slip->bonuses) }}</td>
                        <td>{{ rtrim(rtrim((string) $slip->absence_days, '0'), '.') }}</td>
                        <td>{{ $money((float) $slip->advances + (float) $slip->deductions) }}</td>
                        <td>{{ $money($slip->insurance_employee) }}</td>
                        <td>{{ $money($slip->tax) }}</td>
                        <td>{{ $money($slip->net) }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td>الإجمالي</td>
                    <td colspan="4"></td>
                    <td>{{ $money($run->insurance_total) }}</td>
                    <td>{{ $money($run->tax_total) }}</td>
                    <td>{{ $money($run->net_total) }}</td>
                </tr>
                <tr class="total">
                    <td>حصة المنشأة في التأمينات</td>
                    <td colspan="7">{{ $money($run->employer_insurance_total) }} ج.م.</td>
                </tr>
            </tbody>
        </table>

        <div class="foot">
            المبالغ بالجنيه المصري. التأمينات 11% على العامل و18.75% على المنشأة من أجر الاشتراك (2,700 إلى 16,700 ج.م.).
            {{ $run->closed_at ? 'أُغلق المسير في '.$run->closed_at->format('d/m/Y') : 'المسير لسه مسودة، الأرقام قابلة للتعديل.' }}
        </div>
    </body>
</html>
