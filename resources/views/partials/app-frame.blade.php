{{--
    Frame for the screens people open most: the shop name, the side
    column and the header, drawn by the server, with the screen's own
    first block included through $shell.

    These pages used to stay blank until app.js parsed, fetched the
    page chunk and mounted Vue (~2 s on a phone). The markup below is
    geometry only — aria-hidden, no links, no handlers, no field
    names — and Vue mounts into #app and replaces it. The side column
    is a placeholder because on a phone it lives behind the drawer
    and is not on the first screen anyway.
--}}
@php
    $shellBusinessName = data_get($page, 'props.business.name');
@endphp
<div data-app-shell aria-hidden="true" class="app-shell flex min-h-screen flex-col md:flex-row">
    <aside
        class="app-sidebar hidden w-60 shrink-0 flex-col overflow-y-auto border-e md:sticky md:top-0 md:flex md:h-screen md:self-start"
    >
        <div class="flex items-center gap-2 px-3 py-3.5">
            <span
                class="grid h-7 w-7 place-items-center rounded-lg bg-[#63bce6] text-[0.8rem] font-extrabold text-[#0b1521]"
            >D</span>
            <span class="text-[0.95rem] font-bold tracking-tight text-white">{{ __('app.name') }}</span>
        </div>
        <div class="flex flex-col gap-1.5 px-2 py-2">
            @for ($row = 0; $row < 10; $row++)
                <div class="h-7 rounded-lg bg-white/10"></div>
            @endfor
        </div>
    </aside>

    <div class="flex min-w-0 flex-1 flex-col">
        {{-- A training shop carries this strip on every page; it is the
             largest painted block there, so the frame draws it too. --}}
        @if (data_get($page, 'props.business.is_sandbox') === true)
            <div class="border-b border-[var(--warn-line)] bg-[var(--warn-bg)] px-4 py-1.5 text-center text-xs font-semibold text-[var(--warn)]">
                {{ __('onboarding.sandbox_banner') }}
            </div>
        @endif
        <header class="app-header sticky top-0 z-20 border-b">
            <div class="flex items-center justify-between gap-3 px-3 py-2.5 sm:px-5">
                <span class="text-ink truncate text-sm font-semibold">
                    {{ $shellBusinessName ?? __('app.name') }}
                </span>
                <div class="flex items-center gap-1.5">
                    <span class="h-9 w-9 shrink-0 rounded-full bg-[var(--solid)]"></span>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-6xl flex-1 px-3 py-4 sm:px-5 sm:py-6">
            @include($shell)
        </main>
    </div>
</div>
