@extends('documents.layout')

@section('title', $payment->payment_type === 'receipt' ? 'سند قبض' : 'سند صرف')

@section('docno')
    {{ $payment->document_number }}
@endsection

@section('dates')
    التاريخ {{ $payment->created_at->format('d/m/Y') }}
@endsection

@section('seller_label', 'المستلم')

@section('grand_label', 'المبلغ')

@section('party_label', ($payment->party_type ?? 'customer') === 'supplier' ? 'المورد' : 'العميل')

@section('party')
    <div class="pname">{{ $partyName }}</div>
    @if ($partyPhone)
        <div class="pline">هاتف: {{ $partyPhone }}</div>
    @endif
@endsection

@section('columns')
    <th style="width:8mm">#</th>
    <th>البيان</th>
    <th style="width:30mm" class="r">المبلغ</th>
@endsection

@section('rows')
    @forelse ($rows as $index => $row)
        <tr>
            <td class="c">{{ $index + 1 }}</td>
            <td>{{ $row['document'] }}</td>
            <td class="r num">{{ number_format($row['amount'], 2, '.', ',') }}</td>
        </tr>
    @empty
        <tr>
            <td class="c">1</td>
            <td>قيمة السند</td>
            <td class="r num">{{ number_format((float) $payment->total_amount, 2, '.', ',') }}</td>
        </tr>
    @endforelse
@endsection

@section('totals')
    @if ($methodNames !== '')
        <tr>
            <td>طريقة الدفع</td>
            <td class="v">{{ $methodNames }}</td>
        </tr>
    @endif
@endsection

@section('extra')
    @if ($payment->notes)
        <p style="margin-top:4mm; font-size:8.5pt;">ملاحظات: {{ $payment->notes }}</p>
    @endif
@endsection
