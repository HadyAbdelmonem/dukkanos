<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../Layouts/AppLayout.vue";
import LegalFooter from "../../Components/LegalFooter.vue";

// Forgot-password page (F2.1). The reply is always the same generic
// message, whether or not the email exists — account existence cannot
// be probed from here.
const props = defineProps<{
    shop?: { name: string; login_path: string; forgot_password_path: string } | null;
}>();

const form = useForm({
    email: "",
});

function submit(): void {
    form.post(props.shop?.forgot_password_path ?? "/forgot-password");
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto max-w-md">
            <h1 class="text-2xl font-bold">{{ $t("auth.forgot_heading") }}</h1>
            <p class="mt-2 text-sm text-slate-600">{{ $t("auth.forgot_description") }}</p>

            <form class="mt-6 flex flex-col gap-4" novalidate @submit.prevent="submit">
                <div>
                    <label for="email" class="block text-sm font-medium text-slate-700">
                        {{ $t("auth.email") }}
                    </label>
                    <input
                        id="email"
                        v-model="form.email"
                        type="email"
                        required
                        autocomplete="email"
                        autofocus
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.email" class="mt-1 text-sm text-red-600">
                        {{ form.errors.email }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("auth.send_reset_link") }}
                </button>
            </form>

            <a
                :href="props.shop?.login_path ?? '/login'"
                class="mt-4 inline-block text-sm text-slate-600 underline"
            >
                {{ $t("auth.back_to_login") }}
            </a>

            <LegalFooter />
        </div>
    </AppLayout>
</template>
