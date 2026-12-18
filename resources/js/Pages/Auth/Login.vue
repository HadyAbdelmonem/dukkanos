<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import LegalFooter from "../../Components/LegalFooter.vue";
import { ref } from "vue";
import { BarChart3, Eye, EyeOff, Lock, ShieldCheck, Wallet } from "lucide-vue-next";
import ThemeToggle from "../../Components/ThemeToggle.vue";

// Login page (F2.1). Validation errors (wrong credentials, throttling)
// come back on the `email` field from the backend.
// Visual redesign (Dec 2026): a full-height split screen — the product
// panel on one side, one quiet card on the other — instead of a form
// floating inside the app shell.
// Sign-in at a shop address (Phase 18, F18.4): the form posts
// back under /s/<slug> so the server authenticates against that
// shop; the plain /login page passes no shop.
const props = defineProps<{
    shop?: {
        name: string;
        address: string | null;
        login_path: string;
        forgot_password_path: string;
        reset_password_path: string;
    } | null;
}>();

const form = useForm({
    email: "",
    password: "",
    remember: false,
});

const showPassword = ref(false);

function submit(): void {
    form.post(props.shop?.login_path ?? "/login", {
        onFinish: () => form.reset("password"),
    });
}
</script>

<template>
    <Head :title="$t('auth.login_heading')" />

    <div class="app-shell grid min-h-screen md:grid-cols-[1.05fr_1fr]">
        <!-- Product panel: hidden on phones, where the form is all that matters. -->
        <aside
            class="relative hidden flex-col justify-between overflow-hidden bg-[var(--sidebar)] p-10 text-white md:flex"
        >
            <div
                class="pointer-events-none absolute inset-0 opacity-70"
                style="
                    background-image:
                        radial-gradient(
                            560px 320px at 85% -10%,
                            rgb(99 188 230 / 0.28),
                            transparent 70%
                        ),
                        radial-gradient(
                            420px 280px at 0% 100%,
                            rgb(79 209 165 / 0.16),
                            transparent 70%
                        );
                "
            />
            <div class="relative">
                <div class="flex items-center gap-2.5">
                    <span
                        class="grid h-9 w-9 place-items-center rounded-xl bg-[#63bce6] text-base font-extrabold text-[#0b1521]"
                    >
                        D
                    </span>
                    <span class="text-lg font-bold tracking-tight">{{ $t("app.name") }}</span>
                </div>
                <p class="mt-10 max-w-sm text-2xl leading-snug font-bold">
                    {{ $t("auth.login_panel_title") }}
                </p>
                <p class="mt-3 max-w-sm text-sm leading-relaxed text-[#a9bccd]">
                    {{ $t("auth.login_panel_subtitle") }}
                </p>
            </div>

            <ul class="relative mt-10 flex flex-col gap-3 text-sm text-[#c8d6e3]">
                <li class="flex items-center gap-3">
                    <BarChart3 class="h-4 w-4 shrink-0 text-[#63bce6]" />
                    {{ $t("auth.login_panel_point_sales") }}
                </li>
                <li class="flex items-center gap-3">
                    <Wallet class="h-4 w-4 shrink-0 text-[#63bce6]" />
                    {{ $t("auth.login_panel_point_money") }}
                </li>
                <li class="flex items-center gap-3">
                    <ShieldCheck class="h-4 w-4 shrink-0 text-[#63bce6]" />
                    {{ $t("auth.login_panel_point_records") }}
                </li>
            </ul>

            <p class="relative text-xs text-[#7f96ad]">{{ $t("app.footer.tagline") }}</p>
        </aside>

        <div class="flex flex-col px-4 py-6 sm:px-8">
            <div class="flex items-center justify-between md:justify-end">
                <span class="text-ink flex items-center gap-2 text-sm font-bold md:hidden">
                    <span
                        class="grid h-7 w-7 place-items-center rounded-lg bg-[var(--solid)] text-xs font-extrabold text-white"
                    >
                        D
                    </span>
                    {{ $t("app.name") }}
                </span>
                <ThemeToggle />
            </div>

            <div class="flex flex-1 items-center justify-center">
                <div class="w-full max-w-sm">
                    <h1 class="text-ink text-xl font-bold">
                        {{
                            props.shop
                                ? $t("platform.login_to_shop", { shop: props.shop.name })
                                : $t("auth.login_heading")
                        }}
                    </h1>
                    <p v-if="props.shop?.address" class="text-sm text-slate-500" dir="ltr">
                        {{ props.shop.address }}
                    </p>
                    <p class="text-ink-muted mt-1 text-sm">{{ $t("auth.login_subheading") }}</p>

                    <form class="mt-6 flex flex-col gap-4" novalidate @submit.prevent="submit">
                        <div>
                            <label for="email" class="text-ink-soft block text-xs font-semibold">
                                {{ $t("auth.email") }}
                            </label>
                            <input
                                id="email"
                                v-model="form.email"
                                type="email"
                                required
                                autocomplete="email"
                                autofocus
                                class="mt-1 w-full rounded-lg border px-3 py-2.5 text-sm"
                            />
                            <p
                                v-if="form.errors.email"
                                class="text-money-out mt-1 text-xs font-medium"
                            >
                                {{ form.errors.email }}
                            </p>
                        </div>

                        <div>
                            <label for="password" class="text-ink-soft block text-xs font-semibold">
                                {{ $t("auth.password_label") }}
                            </label>
                            <div class="relative mt-1">
                                <input
                                    id="password"
                                    v-model="form.password"
                                    :type="showPassword ? 'text' : 'password'"
                                    required
                                    autocomplete="current-password"
                                    class="w-full rounded-lg border px-3 py-2.5 pe-11 text-sm"
                                />
                                <button
                                    type="button"
                                    class="text-ink-muted hover:text-ink absolute inset-y-0 end-0 grid w-10 place-items-center"
                                    :aria-label="
                                        showPassword
                                            ? $t('auth.hide_password')
                                            : $t('auth.show_password')
                                    "
                                    @click="showPassword = !showPassword"
                                >
                                    <EyeOff v-if="showPassword" class="h-4 w-4" />
                                    <Eye v-else class="h-4 w-4" />
                                </button>
                            </div>
                            <p
                                v-if="form.errors.password"
                                class="text-money-out mt-1 text-xs font-medium"
                            >
                                {{ form.errors.password }}
                            </p>
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <label
                                class="text-ink-soft flex items-center gap-2 text-xs font-medium"
                            >
                                <input
                                    v-model="form.remember"
                                    type="checkbox"
                                    class="h-4 w-4 rounded"
                                />
                                {{ $t("auth.remember_me") }}
                            </label>
                            <a
                                :href="props.shop?.forgot_password_path ?? '/forgot-password'"
                                class="text-brand-ink text-xs font-semibold hover:underline"
                            >
                                {{ $t("auth.forgot_password") }}
                            </a>
                        </div>

                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="btn-primary mt-1 w-full py-2.5"
                        >
                            <Lock class="h-4 w-4" />
                            {{ $t("auth.login") }}
                        </button>
                    </form>
                    <p v-if="!props.shop" class="text-ink-muted mt-5 text-center text-sm">
                        {{ $t("auth.login_no_account") }}
                        <Link href="/register" class="text-brand-ink font-semibold hover:underline">
                            {{ $t("auth.register_cta") }}
                        </Link>
                    </p>
                </div>
            </div>

<LegalFooter />

            <p class="text-ink-faint mt-6 text-center text-[0.7rem] md:text-end">
                {{ $t("app.footer.tagline") }}
            </p>
        </div>
    </div>
</template>
