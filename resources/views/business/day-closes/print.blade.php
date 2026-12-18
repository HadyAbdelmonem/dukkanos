@extends('documents.layout')

@section('title', 'تقفيل يوم')

@section('docno')
    {{ $close->date->format('d/m/Y') }}
@endsection

@section('dates')
    @if ($close->locked_at)
        مُقفل {{ $close->locked_at->format('d/m/Y H:i') }}
    @endif
@endsection

@section('party_label', 'الحالة')

@section('party')
    <div class="pname">{{ __('day_close.'.$close->status) }}</div>
    @if ($close->lockedBy)
        <div class="pline">أقفله: {{ $close->lockedBy->name }}</div>
    @endif
@endsection

@section('columns')
    <th style="width:8mm">#</th>
    <th>الخزنة</th>
    <th style="width:22mm" class="r">افتتاحي</th>
    <th style="width:22mm" class="r">المتوقع</th>
    <th style="width:22mm" class="r">الفعلي</th>
    <th style="width:20mm" class="r">الفرق</th>
@endsection

@section('rows')
    @foreach ($lines as $index => $line)
        <tr>
            <td class="c">{{ $index + 1 }}</td>
            <td>
                {{ $line->cashAccount?->name_ar ?? $line->cash_account_id }}
                <span style="color:#666">{{ $line->cashAccount?->currency }}</span>
            </td>
            <td class="r num">{{ number_format((float) $line->opening_balance, 2, '.', ',') }}</td>
            <td class="r num">{{ number_format((float) $line->expected_close, 2, '.', ',') }}</td>
            <td class="r num">
                @if ($line->actual_close !== null)
                    {{ number_format((float) $line->actual_close, 2, '.', ',') }}
                @else
                    —
                @endif
            </td>
            <td class="r num">{{ number_format((float) $line->variance, 2, '.', ',') }}</td>
        </tr>
    @endforeach
@endsection

@section('grand_label', 'إجمالي الفرق')

@section('totals')
    @foreach ($categoryTotals as $key => $total)
        @if (abs($total) > 0.0001)
            <tr>
                <td>{{ __('day_close.category_'.$key) }}</td>
                <td class="v">{{ number_format($total, 2, '.', ',') }}</td>
            </tr>
        @endif
    @endforeach
@endsection

@section('extra')
    @if ($close->note)
        <p style="margin-top:4mm; font-size:8.5pt;">ملاحظة: {{ $close->note }}</p>
    @endif
@endsection
