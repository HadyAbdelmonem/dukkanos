@extends('documents.layout')

@section('title', 'عرض سعر')

@section('docno')
    {{ $quotation->document_number }}
@endsection

@section('dates')
    التاريخ {{ $quotation->created_at->format('d/m/Y') }}
    @if ($quotation->valid_until ?? null)
        · صالح حتى {{ \Illuminate\Support\Carbon::parse($quotation->valid_until)->format('d/m/Y') }}
    @endif
    @if (($quotation->version ?? 1) > 1)
        · نسخة {{ $quotation->version }}
    @endif
@endsection

@section('party_label', 'العميل')

@section('party')
    <div class="pname">{{ $quotation->customer?->name ?? '—' }}</div>
    @if ($quotation->customer?->phone)
        <div class="pline">هاتف: {{ $quotation->customer->phone }}</div>
    @endif
    @if ($quotation->branch)
        <div class="pline">الفرع: {{ $quotation->branch->name_ar }}</div>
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
    @foreach ($quotation->lines as $index => $line)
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
        <td class="v">{{ number_format((float) $quotation->subtotal_amount, 2, '.', ',') }}</td>
    </tr>
    @if ((float) $quotation->discount_amount != 0.0)
        <tr>
            <td>الخصم</td>
            <td class="v">-{{ number_format(abs((float) $quotation->discount_amount), 2, '.', ',') }}</td>
        </tr>
    @endif
    @if (config('documents.show_tax'))
        <tr>
            <td>منها ض.ق.م 14% (مشمولة)</td>
            <td class="v">{{ number_format((float) $quotation->tax_amount, 2, '.', ',') }}</td>
        </tr>
        <tr>
            <td>الصافي قبل الضريبة</td>
            <td class="v">{{ number_format((float) $quotation->subtotal_amount - (float) $quotation->tax_amount, 2, '.', ',') }}</td>
        </tr>
    @endif
@endsection

@section('extra')
    @if ($quotation->notes)
        <p style="margin-top:4mm; font-size:8.5pt;">ملاحظات: {{ $quotation->notes }}</p>
    @endif
@endsection
