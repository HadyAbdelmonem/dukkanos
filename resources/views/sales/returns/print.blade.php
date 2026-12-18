@extends('documents.layout')

@section('title', 'مرتجع بيع')

@section('docno')
    {{ $salesReturn->document_number }}
@endsection

@section('dates')
    التاريخ {{ $salesReturn->created_at->format('d/m/Y') }}
    @if ($salesReturn->invoice)
        · أصل الفاتورة {{ $salesReturn->invoice->document_number }}
    @endif
@endsection

@section('party_label', 'العميل')

@section('party')
    <div class="pname">{{ $salesReturn->customer?->name ?? '—' }}</div>
    @if ($salesReturn->customer?->phone)
        <div class="pline">هاتف: {{ $salesReturn->customer->phone }}</div>
    @endif
    @if ($salesReturn->branch)
        <div class="pline">الفرع: {{ $salesReturn->branch->name_ar }}</div>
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
    @foreach ($salesReturn->lines as $index => $line)
        <tr>
            <td class="c">{{ $index + 1 }}</td>
            <td>
                {{ $line->product?->name_ar ?? '—' }}@if ($line->variant) — {{ $line->variant->name }}@endif
            </td>
            <td class="c">{{ $line->unit?->name_ar ?? '' }}</td>
            <td class="c num">{{ rtrim(rtrim(number_format((float) $line->unit_quantity, 2, '.', ','), '0'), '.') }}</td>
            <td class="r num">{{ number_format($doc['rows'][$index]['unit'], 2, '.', ',') }}</td>
            <td class="r num">{{ number_format($doc['rows'][$index]['total'], 2, '.', ',') }}</td>
        </tr>
    @endforeach
@endsection

@section('totals')
    @php($rate = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'))
    @if ($doc['discount']['amount'] > 0)
        <tr>
            <td>الإجمالي قبل الخصم</td>
            <td class="v">{{ number_format($doc['lines_total'] + $doc['discount']['amount'], 2, '.', ',') }}</td>
        </tr>
        <tr>
            <td>{{ $doc['discount']['rate'] !== null ? 'خصم '.$rate($doc['discount']['rate']).'%' : 'خصم '.number_format($doc['discount']['amount'], 2, '.', ',').' ج.م' }}</td>
            <td class="v">-{{ number_format($doc['discount']['amount'], 2, '.', ',') }}</td>
        </tr>
    @endif
    @if ($doc['addition']['amount'] > 0)
        <tr>
            <td>الإجمالي قبل الزيادة</td>
            <td class="v">{{ number_format($doc['lines_total'] - $doc['addition']['amount'], 2, '.', ',') }}</td>
        </tr>
        <tr>
            <td>{{ $doc['addition']['rate'] !== null ? 'زيادة '.$rate($doc['addition']['rate']).'%' : 'زيادة '.number_format($doc['addition']['amount'], 2, '.', ',').' ج.م' }}</td>
            <td class="v">{{ number_format($doc['addition']['amount'], 2, '.', ',') }}</td>
        </tr>
    @endif
    @if ($doc['tax'] > 0)
        <tr>
            <td>{{ $doc['tax_included'] ? 'منها ض.ق.م' : 'ض.ق.م' }} {{ $rate($doc['tax_rate']) }}%</td>
            <td class="v">{{ number_format($doc['tax'], 2, '.', ',') }}</td>
        </tr>
    @endif
@endsection

@section('extra')
    <p style="margin-top:4mm; font-size:8.5pt;">
        النوع: {{ __('sales.return_'.$salesReturn->return_type) }}
        · التصرف: {{ __('sales.disposition_'.$salesReturn->disposition) }}
        @if ($salesReturn->reason)
            · السبب: {{ $salesReturn->reason }}
        @endif
        @if ($salesReturn->appliedToInvoice)
            · يُخصم من {{ $salesReturn->appliedToInvoice->document_number }}
        @endif
    </p>
@endsection
