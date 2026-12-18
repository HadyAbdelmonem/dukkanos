@extends('documents.layout')

@section('title', 'فاتورة شراء')

@section('docno')
    {{ $invoice->document_number }}
@endsection

@section('dates')
    التاريخ {{ $invoice->created_at->format('d/m/Y') }}
    @if ($invoice->supplier_invoice_number ?? null)
        · فاتورة المورد {{ $invoice->supplier_invoice_number }}
    @endif
    @if ($invoice->due_date ?? null)
        · الاستحقاق {{ \Illuminate\Support\Carbon::parse($invoice->due_date)->format('d/m/Y') }}
    @endif
@endsection

@section('seller_label', 'المشتري')

@section('party_label', 'المورد')

@section('party')
    <div class="pname">{{ $invoice->supplier?->name ?? '—' }}</div>
    @if ($invoice->supplier?->code ?? null)
        <div class="pline">كود: {{ $invoice->supplier->code }}</div>
    @endif
    @if ($invoice->warehouse)
        <div class="pline">المخزن: {{ $invoice->warehouse->name }}</div>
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
    @if ($invoice->notes)
        <p style="margin-top:4mm; font-size:8.5pt;">ملاحظات: {{ $invoice->notes }}</p>
    @endif
@endsection
