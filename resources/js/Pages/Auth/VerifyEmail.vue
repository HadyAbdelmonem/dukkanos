<script setup lang="ts">
import { Head, Link, router, useForm } from "@inertiajs/vue3";
import LegalFooter from "../../Components/LegalFooter.vue";
import { ref } from "vue";

// Code entry (18 Dec 2026). The account exists but cannot sign in
// until this code is confirmed, so this screen also carries the
// resend, with the same 30-minute expiry the server enforces.
const props = defineProps<{
    email: string;
    expiresInMinutes: number;
    sentAt: string | null;
}>();

const form = useForm({ code: "" });
const resending = ref(false);

function submit(): void {
    form.post("/verify-email", {
        onFinish: () => form.reset("code"),
    });
}

function resend(): void {
    resending.value = true;
    router.post("/verify-email/resend", {}, { onFinish: () => (resending.value = false) });
}
</script>

<template>
    <Head :title="$t('auth.register_verify_title')" />

    <div class="grid min-h-screen place-items-center bg-slate-100 px-4 py-10">
        <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <h1 class="text-2xl font-bold text-slate-900">{{ $t("auth.register_verify_title") }}</h1>
            <p class="mt-2 text-sm text-slate-500">
                {{ $t("auth.register_verify_subtitle", { email: props.email }) }}
            </p>

            <form class="mt-6 flex flex-col gap-4" novalidate @submit.prevent="submit">
                <div>
                    <label for="code" class="block text-sm font-medium text-slate-700">
                        {{ $t("auth.register_code") }}
                    </label>
                    <input
                        id="code"
                        v-model="form.code"
                        type="text"
                        inputmode="numeric"
                        maxlength="6"
                        dir="ltr"
                        autocomplete="one-time-code"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-3 text-center text-2xl font-bold tracking-[0.4em] focus:border-slate-900 focus:outline-none"
                    />
                    <p v-if="form.errors.code" class="mt-1 text-xs text-red-600">{{ form.errors.code }}</p>
                    <p class="mt-2 text-xs text-slate-500">
                        {{ $t("emails.verification_expiry", { minutes: String(props.expiresInMinutes) }) }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
                >
                    {{ $t("auth.register_verify_submit") }}
                </button>

                <button
                    type="button"
                    :disabled="resending"
                    class="w-full rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-60"
                    @click="resend"
                >
                    {{ $t("auth.register_resend") }}
                </button>
            </form>

            <p class="mt-6 text-sm text-slate-500">
                <Link href="/login" class="font-medium text-slate-900 underline">{{ $t("auth.back_to_login") }}</Link>
            </p>

            <LegalFooter />
        </div>
    </div>
</template>
