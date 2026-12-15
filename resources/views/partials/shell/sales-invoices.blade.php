{{--
    The sales invoice list, painted by the server: heading, the table
    header row and the first invoices with their real numbers. The
    filter bar is left out — its fields are the app's job — and Vue
    replaces the whole frame on mount.
--}}
@php
    $invoices = data_get($page, 'props.invoices.data', []);
    $invoices = is_array($invoices) ? array_slice($invoices, 0, 6) : [];
    $statuses = [
        'draft' => __('sales.draft'),
        'posted' => __('sales.posted'),
        'cancelled' => __('sales.cancelled'),
    ];
    $money = static function (mixed $value): string {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return '—';
        }

        return number_format((float) $value, 2, '.', ',');
    };
    $columns = [
        __('sales.document_number'),
        __('sales.customer'),
        __('sales.salesperson'),
        __('sales.branch'),
        __('sales.status'),
        __('sales.total'),
        __('sales.outstanding'),
        __('sales.due_date'),
    ];
    if (data_get($page, 'props.canViewProfit') === true) {
        $columns[] = __('sales.profit');
    }
    $columns[] = __('sales.notes');
    $columns[] = __('sales.created_at');
@endphp
<div class="mx-auto flex max-w-6xl flex-col gap-6">
    <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
        <h1 class="text-2xl font-bold">{{ __('sales.invoices') }}</h1>
    </div>

    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="w-full text-sm">
            <thead>
                <tr class="bg-slate-50">
                    @foreach ($columns as $column)
                        <th class="px-4 py-2 text-start font-medium text-slate-500">{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($invoices as $invoice)
                    <tr class="border-t border-slate-200">
                        <td class="px-4 py-2">{{ data_get($invoice, 'document_number') }}</td>
                        <td class="px-4 py-2">{{ data_get($invoice, 'customer.name') }}</td>
                        <td class="px-4 py-2">{{ data_get($invoice, 'salesperson.name') ?? '—' }}</td>
                        <td class="px-4 py-2">{{ data_get($invoice, 'branch.name_ar') ?? '—' }}</td>
                        <td class="px-4 py-2">{{ $statuses[data_get($invoice, 'status')] ?? data_get($invoice, 'status') }}</td>
                        <td class="px-4 py-2">{{ $money(data_get($invoice, 'total_amount')) }}</td>
                        <td class="px-4 py-2">{{ $money(data_get($invoice, 'outstanding_amount')) }}</td>
                        <td class="px-4 py-2">{{ data_get($invoice, 'due_date') ?? '—' }}</td>
                        @if (data_get($page, 'props.canViewProfit') === true)
                            <td class="px-4 py-2">{{ $money(data_get($invoice, 'profit.profit')) }}</td>
                        @endif
                        <td class="px-4 py-2">{{ data_get($invoice, 'notes') }}</td>
                        <td class="px-4 py-2">{{ data_get($invoice, 'created_at') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
