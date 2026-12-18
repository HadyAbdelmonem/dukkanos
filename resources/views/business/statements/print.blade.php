@extends('documents.layout')

@section('title', ($partyType ?? 'customer') === 'supplier' ? 'كشف حساب مورد' : 'كشف حساب عميل')

@section('docno')
    {{ $statement['party']['code'] ?? '' }}
@endsection

@section('dates')
    من {{ \Carbon\CarbonImmutable::parse($from)->format('d/m/Y') }}
    إلى {{ \Carbon\CarbonImmutable::parse($to)->format('d/m/Y') }}
@endsection

@section('party_label', ($partyType ?? 'customer') === 'supplier' ? 'المورد' : 'العميل')

@section('party')
    <div class="pname">{{ $statement['party']['name'] ?? '—' }}</div>
    <div class="pline">الرصيد الافتتاحي: {{ number_format((float) $statement['opening_balance'], 2, '.', ',') }}</div>
@endsection

@section('columns')
    <th style="width:20mm" class="c">التاريخ</th>
    <th>المستند</th>
    <th style="width:25mm" class="r">مدين</th>
    <th style="width:25mm" class="r">دائن</th>
    <th style="width:28mm" class="r">الرصيد</th>
@endsection

@section('rows')
    @foreach ($statement['lines'] as $line)
        <tr>
            <td class="c num">{{ \Carbon\CarbonImmutable::parse($line['date'])->format('d/m/Y') }}</td>
            <td>
                {{ $line['number'] ?? __('statements.'.$line['type']) }}
                @if ($line['number'] && in_array($line['type'], ['document_cancelled', 'refund', 'sales_return', 'payment_reversal'], true))
                    — {{ __('statements.'.$line['type']) }}
                @endif
            </td>
            <td class="r num">{{ (float) $line['debit'] ? number_format((float) $line['debit'], 2, '.', ',') : '—' }}</td>
            <td class="r num">{{ (float) $line['credit'] ? number_format((float) $line['credit'], 2, '.', ',') : '—' }}</td>
            <td class="r num">{{ number_format((float) $line['running_balance'], 2, '.', ',') }}</td>
        </tr>
    @endforeach
@endsection

@section('grand_label', 'الرصيد الختامي')

@section('totals')
    <tr>
        <td>عدد الحركات</td>
        <td class="v">{{ count($statement['lines']) }}</td>
    </tr>
@endsection
