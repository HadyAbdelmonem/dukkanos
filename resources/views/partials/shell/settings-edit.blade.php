{{--
    Settings, painted by the server: the heading is the largest block on
    the screen, so it is drawn here with the same words and the same
    width the app uses. Placeholder only — no form, no fields.
--}}
<div class="mx-auto flex w-full max-w-2xl flex-col gap-6">
    <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
        <h1 class="text-2xl font-bold">
            {{ __('business.edit_settings') }} — {{ data_get($page, 'props.business.name') }}
        </h1>
    </div>
</div>
