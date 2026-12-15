{{--
    First paint for the sign-in screen, rendered by the server.

    The login page used to stay blank until app.js parsed, downloaded
    the active language file and mounted Vue — ~2 s on a phone. The
    browser can paint this markup as soon as the stylesheet lands,
    then Vue mounts into #app and replaces it with the real form.

    It is a placeholder: aria-hidden, no handlers, no input names. The
    real fields arrive with the app, so nothing here can be submitted
    or confuse a password manager.
--}}
<div data-login-shell aria-hidden="true" class="app-shell grid min-h-screen md:grid-cols-[1.05fr_1fr]">
    <aside class="relative hidden flex-col justify-between overflow-hidden bg-[var(--sidebar)] p-10 text-white md:flex">
        <div class="relative">
            <div class="flex items-center gap-2.5">
                <span class="grid h-9 w-9 place-items-center rounded-xl bg-[#63bce6] text-base font-extrabold text-[#0b1521]">D</span>
                <span class="text-lg font-bold tracking-tight">{{ __('app.name') }}</span>
            </div>
            <p class="mt-10 max-w-sm text-2xl leading-snug font-bold">{{ __('auth.login_panel_title') }}</p>
            <p class="mt-3 max-w-sm text-sm leading-relaxed text-[#a9bccd]">{{ __('auth.login_panel_subtitle') }}</p>
        </div>
        <p class="relative text-xs text-[#7f96ad]">{{ __('app.footer.tagline') }}</p>
    </aside>

    <div class="flex flex-col px-4 py-6 sm:px-8">
        <div class="flex items-center justify-between md:justify-end">
            <span class="text-ink flex items-center gap-2 text-sm font-bold md:hidden">
                <span class="grid h-7 w-7 place-items-center rounded-lg bg-[var(--solid)] text-xs font-extrabold text-white">D</span>
                {{ __('app.name') }}
            </span>
        </div>

        <div class="flex flex-1 items-center justify-center">
            <div class="w-full max-w-sm">
                <h1 class="text-ink text-xl font-bold">{{ __('auth.login_heading') }}</h1>
                <p class="text-ink-muted mt-1 text-sm">{{ __('auth.login_subheading') }}</p>

                <div class="mt-6 flex flex-col gap-4">
                    <div>
                        <span class="text-ink-soft block text-xs font-semibold">{{ __('auth.email') }}</span>
                        <div class="mt-1 h-11 w-full rounded-lg border"></div>
                    </div>
                    <div>
                        <span class="text-ink-soft block text-xs font-semibold">{{ __('auth.password_label') }}</span>
                        <div class="mt-1 h-11 w-full rounded-lg border"></div>
                    </div>
                    <div class="h-11 w-full rounded-lg bg-[var(--solid)]"></div>
                </div>
            </div>
        </div>
    </div>
</div>
