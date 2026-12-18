<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import LegalFooter from "../../Components/LegalFooter.vue";

// Public sign-up (18 Dec 2026). One card, no marketing panel: the
// person arriving here wants an account, not a tour. The server
// creates the account unverified and mails a 6-digit code, so the
// next screen is always the code entry.
const form = useForm({
    name: "",
    email: "",
    password: "",
    password_confirmation: "",
    terms: false as boolean,
});

function submit(): void {
    form.post("/register", {
        onFinish: () => form.reset("password", "password_confirmation"),
    });
}
</script>

<template>
    <Head :title="$t('auth.register_title')" />

    <div class="grid min-h-screen place-items-center bg-slate-100 px-4 py-10">
        <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <div class="flex items-center gap-2.5">
                <span class="grid h-9 w-9 place-items-center rounded-xl bg-[#63bce6] text-base font-extrabold text-[#0b1521]">
                    D
                </span>
                <span class="text-lg font-bold tracking-tight">{{ $t("app.name") }}</span>
            </div>

            <h1 class="mt-6 text-2xl font-bold text-slate-900">{{ $t("auth.register_title") }}</h1>
            <p class="mt-2 text-sm text-slate-500">{{ $t("auth.register_subtitle") }}</p>

            <form class="mt-6 flex flex-col gap-4" novalidate @submit.prevent="submit">
                <div>
                    <label for="name" class="block text-sm font-medium text-slate-700">{{ $t("auth.name") }}</label>
                    <input
                        id="name"
                        v-model="form.name"
                        type="text"
                        autocomplete="name"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
                    />
                    <p v-if="form.errors.name" class="mt-1 text-xs text-red-600">{{ form.errors.name }}</p>
                </div>

                <div>
                    <label for="email" class="block text-sm font-medium text-slate-700">{{ $t("auth.email") }}</label>
                    <input
                        id="email"
                        v-model="form.email"
                        type="email"
                        dir="ltr"
                        autocomplete="email"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
                    />
                    <p v-if="form.errors.email" class="mt-1 text-xs text-red-600">{{ form.errors.email }}</p>
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-slate-700">
                        {{ $t("auth.password_label") }}
                    </label>
                    <input
                        id="password"
                        v-model="form.password"
                        type="password"
                        autocomplete="new-password"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
                    />
                    <p v-if="form.errors.password" class="mt-1 text-xs text-red-600">{{ form.errors.password }}</p>
                </div>

                <div>
                    <label for="password_confirmation" class="block text-sm font-medium text-slate-700">
                        {{ $t("auth.new_password_confirmation") }}
                    </label>
                    <input
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        type="password"
                        autocomplete="new-password"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
                    />
                </div>

                <label class="flex items-start gap-2 text-sm text-slate-600">
                    <input v-model="form.terms" type="checkbox" class="mt-0.5 rounded border-slate-300" />
                    <span>
                        {{ $t("auth.register_terms_prefix") }}
                        <Link href="/terms" class="font-medium text-slate-900 underline">
                            {{ $t("auth.terms_link") }}
                        </Link>
                        {{ $t("auth.terms_join") }}
                        <Link href="/privacy" class="font-medium text-slate-900 underline">
                            {{ $t("auth.privacy_link") }}
                        </Link>
                    </span>
                </label>
                <p v-if="form.errors.terms" class="text-xs text-red-600">{{ form.errors.terms }}</p>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="mt-2 w-full rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
                >
                    {{ $t("auth.register_submit") }}
                </button>
            </form>

            <p class="mt-6 text-sm text-slate-500">
                {{ $t("auth.register_have_account") }}
                <Link href="/login" class="font-medium text-slate-900 underline">{{ $t("auth.login") }}</Link>
            </p>

            <LegalFooter />
        </div>
    </div>
</template>
