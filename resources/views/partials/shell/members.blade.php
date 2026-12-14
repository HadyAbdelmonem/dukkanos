{{--
    Members, painted by the server: the invite card with its hint line,
    which is the largest block on the screen. Placeholder only — no
    form, no fields, no handlers.
--}}
<div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
    <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
        <h1 class="text-2xl font-bold">{{ __('members.members') }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ data_get($page, 'props.business.name') }}</p>
    </div>

    <div class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3">
        <h2 class="text-base font-semibold">{{ __('members.invite_member') }}</h2>
        <p class="text-sm text-slate-500">{{ __('members.invite_hint_new') }}</p>
    </div>
</div>
