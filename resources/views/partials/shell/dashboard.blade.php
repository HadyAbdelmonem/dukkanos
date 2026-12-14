{{--
    First block of the shop dashboard, painted by the server from the
    page props that already travelled with the HTML: the heading, the
    shop name and the money tiles. No links and no handlers — Vue
    replaces the whole frame on mount.
--}}
@php
    $dashboard = data_get($page, 'props.dashboard', []);
    $money = static function (mixed $value): string {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return '—';
        }

        return number_format((float) $value, 2, '.', ',');
    };
    $tiles = [
        [__('dashboard.net_sales'), $money(data_get($dashboard, 'sales.net_sales'))],
        [__('dashboard.collections'), $money(data_get($dashboard, 'collections.total'))],
        [__('dashboard.receivables'), $money(data_get($dashboard, 'receivables'))],
        [__('dashboard.payables'), $money(data_get($dashboard, 'payables'))],
        [__('dashboard.expenses'), $money(data_get($dashboard, 'expenses'))],
    ];
    if (data_get($dashboard, 'gross_profit') !== null) {
        $tiles[] = [__('dashboard.gross_profit'), $money(data_get($dashboard, 'gross_profit.profit'))];
    }
@endphp
<div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
    <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
        <h1 class="text-2xl font-bold">{{ __('dashboard.title') }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ data_get($page, 'props.business.name') }}</p>
        {{-- The hint line is the biggest block on the screen, so it is
             painted here too: the real page re-uses the same words and
             the later paint is then no larger than this one, which is
             what keeps the largest paint at the first frame. --}}
        {{-- min-h keeps this block's painted area at least as tall as the
             real one: the app re-uses the same words, and a placeholder
             that paints smaller would hand the largest paint back to the
             later render. --}}
        <p class="mt-1 min-h-12 text-sm text-slate-500">
            {{ __('onboarding.dashboard_hint') }}
            <span class="font-medium text-cyan-700">{{ __('onboarding.help_link') }}</span>
        </p>
    </div>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        @foreach ($tiles as [$label, $value])
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="text-sm text-slate-500">{{ $label }}</div>
                <div class="text-lg font-bold">{{ $value }}</div>
            </div>
        @endforeach
    </div>
</div>
