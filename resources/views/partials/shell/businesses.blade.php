{{--
    The shop list ("أنشطتي التجارية"), painted by the server: heading
    plus the first rows with their real names. Placeholder only —
    aria-hidden, no links — replaced when Vue mounts.
--}}
@php
    $businesses = data_get($page, 'props.businesses', []);
@endphp
<div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
    <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
        <h1 class="text-2xl font-bold">{{ __('business.my_businesses') }}</h1>
    </div>

    <ul class="flex flex-col gap-3">
        @foreach (array_slice(is_array($businesses) ? $businesses : [], 0, 6) as $row)
            <li class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="text-base font-semibold text-slate-900">{{ data_get($row, 'name') }}</div>
                <p class="mt-0.5 text-sm text-slate-500">
                    {{ __('business.activity_'.(data_get($row, 'activity_preset') ?? 'general')) }}
                    · {{ data_get($row, 'base_currency') }}
                    · {{ __('business.status_'.(data_get($row, 'status') ?? 'active')) }}
                </p>
            </li>
        @endforeach
    </ul>
</div>
