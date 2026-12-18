@extends('documents.layout')

@section('title', config('documents.show_tax') ? 'فاتورة ضريبية' : 'فاتورة')

@section('docno')
    {{ $invoice->document_number }}
@endsection

@section('dates')
    التاريخ {{ $invoice->created_at->format('d/m/Y') }}
    @if ($invoice->due_date ?? null)
        · الاستحقاق {{ \Illuminate\Support\Carbon::parse($invoice->due_date)->format('d/m/Y') }}
    @endif
@endsection

@section('party_label', 'العميل')

@section('party')
    <div class="pname">{{ $invoice->customer?->name ?? '—' }}</div>
    @if ($invoice->customer?->phone)
        <div class="pline">هاتف: {{ $invoice->customer->phone }}</div>
    @endif
    @if ($invoice->branch)
        <div class="pline">الفرع: {{ $invoice->branch->name_ar }}</div>
    @endif
@endsection

@section('columns')
    <th style="width:8mm">#</th>
    <th>الصنف</th>
    <th style="width:15mm" class="c">الوحدة</th>
    <th style="width:13mm" class="c">الكمية</th>
    <th style="width:20mm" class="r">السعر</th>
    <th style="width:23mm" class="r">الإجمالي</th>
@endsection

@section('rows')
    @foreach ($invoice->lines as $index => $line)
        <tr>
            <td class="c">{{ $index + 1 }}</td>
            <td>
                {{ $line->product?->name_ar ?? '—' }}@if ($line->variant) — {{ $line->variant->name }}@endif
            </td>
            <td class="c">{{ $line->unit?->name_ar ?? '' }}</td>
            <td class="c num">{{ rtrim(rtrim(number_format((float) $line->unit_quantity, 2, '.', ','), '0'), '.') }}</td>
            <td class="r num">{{ number_format((float) $line->unit_price, 2, '.', ',') }}</td>
            <td class="r num">{{ number_format((float) $line->line_total, 2, '.', ',') }}</td>
        </tr>
    @endforeach
@endsection

@section('totals')
    <tr>
        <td>الإجمالي قبل الخصم</td>
        <td class="v">{{ number_format((float) $invoice->subtotal_amount, 2, '.', ',') }}</td>
    </tr>
    @if ((float) $invoice->discount_amount > 0)
        <tr>
            <td>الخصم</td>
            <td class="v">-{{ number_format((float) $invoice->discount_amount, 2, '.', ',') }}</td>
        </tr>
    @endif
    @if (config('documents.show_tax'))
        <tr>
            <td>منها ض.ق.م 14% (مشمولة)</td>
            <td class="v">{{ number_format((float) $invoice->tax_amount, 2, '.', ',') }}</td>
        </tr>
        <tr>
            <td>الصافي قبل الضريبة</td>
            <td class="v">{{ number_format((float) $invoice->subtotal_amount - (float) $invoice->tax_amount, 2, '.', ',') }}</td>
        </tr>
    @endif
@endsection

@section('extra')
    @if ($invoice->notes)
        <p style="margin-top:4mm; font-size:8.5pt;">ملاحظات: {{ $invoice->notes }}</p>
    @endif
@endsection
