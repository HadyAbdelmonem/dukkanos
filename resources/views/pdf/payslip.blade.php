<!DOCTYPE html>
<html lang="ar" dir="rtl">
    <head>
        <meta charset="utf-8" />
        <title>قسيمة مرتب {{ $slip->period }} — {{ $employee?->name }}</title>
        <style>
            @page { margin: 14mm 12mm; }
            body { font-family: sans-serif; color: #111; font-size: 12px; }
            h1 { font-size: 18px; margin: 0 0 2px; }
            .muted { color: #555; font-size: 11px; }
            .head { border-bottom: 1px solid #ccc; padding-bottom: 8px; margin-bottom: 12px; }
            table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
            th, td { border: 1px solid #d5d5d5; padding: 6px 8px; text-align: right; }
            th { background: #f2f4f7; font-weight: bold; }
            .total td { font-weight: bold; background: #f7f9fc; }
            .net { font-size: 15px; }
            .foot { margin-top: 14px; color: #555; font-size: 10px; border-top: 1px solid #ddd; padding-top: 6px; }
        </style>
    </head>
    <body>
        <div class="head">
            <h1>{{ $business->name }}</h1>
            <div class="muted">قسيمة مرتب — {{ $slip->period }}</div>
            <div class="muted">
                {{ $employee?->name }} — {{ $employee?->code }}
                @if ($employee?->job_title) — {{ $employee->job_title }} @endif
                @if ($employee?->hire_date) — تاريخ التعيين {{ $employee->hire_date->format('d/m/Y') }} @endif
            </div>
        </div>

        <table>
            <tr><th colspan="2">المستحقات</th></tr>
            <tr><td>المرتب الأساسي</td><td>{{ $money($slip->basic) }} ج.م.</td></tr>
            <tr><td>مكافآت الشهر</td><td>{{ $money($slip->bonuses) }} ج.م.</td></tr>
            @if ((float) $slip->absence_deduction > 0)
                <tr>
                    <td>
                        خصم غياب
                        @if ((float) $slip->absence_days > 0)
                            ({{ rtrim(rtrim((string) $slip->absence_days, '0'), '.') }} يوم)
                        @endif
                    </td>
                    <td>− {{ $money($slip->absence_deduction) }} ج.م.</td>
                </tr>
            @endif
            @if ((float) $slip->allowance_adjustment > 0)
                <tr>
                    <td>
                        بدل أيام إجازة غير مستخدمة
                        ({{ rtrim(rtrim((string) $slip->allowance_days, '0'), '.') }} مسموحة −
                        {{ rtrim(rtrim((string) $slip->absence_days, '0'), '.') }} غياب) ×
                        {{ $money($slip->day_rate) }}
                        — المسموح {{ rtrim(rtrim((string) $slip->allowance_monthly, '0'), '.') }} ×
                        (حضور {{ rtrim(rtrim((string) $slip->attended_days, '0'), '.') }} ÷
                        {{ \Carbon\CarbonImmutable::createFromFormat('Y-m', $slip->period)->daysInMonth }})
                    </td>
                    <td>+ {{ $money($slip->allowance_adjustment) }} ج.م.</td>
                </tr>
            @endif
            <tr class="total"><td>الإجمالي</td><td>{{ $money($slip->gross) }} ج.م.</td></tr>
        </table>

        <table>
            <tr><th colspan="2">الاستقطاعات</th></tr>
            <tr><td>سلف وخصومات الشهر</td><td>− {{ $money((float) $slip->advances + (float) $slip->deductions) }} ج.م.</td></tr>
            <tr><td>تأمينات اجتماعية</td><td>− {{ $money($slip->insurance_employee) }} ج.م.</td></tr>
            <tr><td>ضريبة كسب العمل</td><td>− {{ $money($slip->tax) }} ج.م.</td></tr>
            @if ((float) $slip->allowance_adjustment < 0)
                <tr>
                    <td>
                        أيام فوق الإجازة المسموحة
                        ({{ rtrim(rtrim((string) $slip->absence_days, '0'), '.') }} غياب −
                        {{ rtrim(rtrim((string) $slip->allowance_days, '0'), '.') }} مسموحة) ×
                        {{ $money($slip->day_rate) }}
                    </td>
                    <td>− {{ $money(abs((float) $slip->allowance_adjustment)) }} ج.م.</td>
                </tr>
            @endif
            <tr class="total net"><td>الصافي المستحق للصرف</td><td>{{ $money($slip->net) }} ج.م.</td></tr>
        </table>

        <table>
            <tr><th colspan="2">على حساب صاحب العمل</th></tr>
            <tr><td>حصة المنشأة في التأمينات</td><td>{{ $money($slip->insurance_employer) }} ج.م.</td></tr>
        </table>

        @if ($slip->notes)
            <div class="muted">ملاحظات: {{ $slip->notes }}</div>
        @endif

        <div class="foot">
            كل المبالغ في القسيمة مُدخلة يدويًا من صاحب العمل. الصفر يعني عدم تطبيق البند.
            حالة المسير: {{ $run?->status === 'closed' ? 'مغلق ومرحّل على كشف الحساب' : 'مسودة غير مرحّلة' }}.
        </div>
    </body>
</html>
