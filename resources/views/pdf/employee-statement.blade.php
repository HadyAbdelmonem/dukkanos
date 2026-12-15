<!DOCTYPE html>
<html lang="ar" dir="rtl">
    <head>
        <meta charset="utf-8" />
        <title>كشف حساب {{ $employee->name }} — {{ $business->name }}</title>
        <style>
            @page { margin: 12mm 10mm; }
            body { font-family: sans-serif; color: #111; font-size: 11px; }
            h1 { font-size: 17px; margin: 0 0 2px; }
            .muted { color: #555; font-size: 10px; }
            .head { border-bottom: 1px solid #ccc; padding-bottom: 8px; margin-bottom: 10px; }
            .tiles { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
            .tiles td { border: 1px solid #d5d5d5; padding: 6px 8px; width: 33%; }
            .tiles .label { color: #555; font-size: 10px; }
            .tiles .value { font-size: 14px; font-weight: bold; }
            table { width: 100%; border-collapse: collapse; }
            th, td { border: 1px solid #d5d5d5; padding: 4px 6px; text-align: right; }
            th { background: #f2f4f7; }
            tr.total td { font-weight: bold; background: #f7f9fc; }
            .foot { margin-top: 12px; color: #555; font-size: 9px; border-top: 1px solid #ddd; padding-top: 6px; }
        </style>
    </head>
    <body>
        <div class="head">
            <h1>{{ $employee->name }} — {{ $employee->code }}</h1>
            <div class="muted">
                {{ $employee->job_title ?? '' }}
                @if ($employee->hire_date) — من {{ $employee->hire_date->format('d/m/Y') }} @endif
                @if ($employee->phone) — {{ $employee->phone }} @endif
            </div>
        </div>

        <table class="tiles">
            <tr>
                <td><div class="label">المرتب الشهري</div><div class="value">{{ $money($employee->salary) }} ج.م.</div></td>
                <td><div class="label">المسحوب</div><div class="value">{{ $money($standing['taken']) }} ج.م.</div></td>
                <td>
                    <div class="label">المستحق</div>
                    <div class="value">{{ $money($standing['balance']) }} ج.م.</div>
                </td>
            </tr>
            <tr>
                <td><div class="label">شهور الاستحقاق</div><div class="value">{{ $standing['months'] }}</div></td>
                <td><div class="label">رصيد الإجازات ({{ $leave['entitlement'] }} يوم/سنة)</div><div class="value">{{ rtrim(rtrim((string) $leave['remaining'], '0'), '.') }} يوم</div></td>
                <td><div class="label">سنوات الخدمة</div><div class="value">{{ $leave['years'] }}</div></td>
            </tr>
        </table>

        <table>
            <thead>
                <tr><th>التاريخ</th><th>النوع</th><th>المبلغ</th><th>ملاحظات</th></tr>
            </thead>
            <tbody>
                @forelse ($transactions as $row)
                    <tr>
                        <td>{{ $row->transaction_date->format('d/m/Y') }}</td>
                        <td>{{ __('hr.type_'.$row->type) }}</td>
                        <td>{{ $money($row->amount) }}</td>
                        <td>{{ $row->notes }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4">مفيش حركات مالية.</td></tr>
                @endforelse
                <tr class="total">
                    <td colspan="2">إجمالي المسحوب (سلف + خصومات + صرف + تأمينات + ضريبة)</td>
                    <td colspan="2">{{ $money($standing['taken']) }} ج.م.</td>
                </tr>
            </tbody>
        </table>

        <div class="foot">
            المستحق = المرتب × عدد الشهور من تاريخ التعيين + المكافآت − (السلف + الخصومات + المرتبات المصروفة + التأمينات + الضريبة).
            صدر بتاريخ {{ now()->format('d/m/Y H:i') }}.
        </div>
    </body>
</html>
