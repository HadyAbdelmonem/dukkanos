<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../Layouts/AppLayout.vue";

// Challenge (F2.2): after a password login, a 2FA user proves possession
// with a current TOTP code — or one of the 8 recovery codes.
const form = useForm({
    code: "",
});

function submit(): void {
    form.post("/two-factor/challenge");
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto max-w-md">
            <h1 class="text-2xl font-bold">{{ $t("two_factor.challenge_title") }}</h1>
            <p class="mt-2 text-sm text-slate-600">{{ $t("two_factor.challenge_help") }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $t("two_factor.recovery_code_hint") }}</p>

            <form class="mt-6 flex flex-col gap-4" novalidate @submit.prevent="submit">
                <div>
                    <label for="code" class="block text-sm font-medium text-slate-700">
                        {{ $t("two_factor.code_label") }}
                    </label>
                    <input
                        id="code"
                        v-model="form.code"
                        type="text"
                        inputmode="text"
                        autocomplete="one-time-code"
                        required
                        autofocus
                        maxlength="11"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm tracking-widest"
                    />
                    <p v-if="form.errors.code" class="mt-1 text-sm text-red-600">
                        {{ form.errors.code }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("two_factor.verify") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
