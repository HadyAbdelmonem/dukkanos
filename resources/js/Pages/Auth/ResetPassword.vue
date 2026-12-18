<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../Layouts/AppLayout.vue";
import LegalFooter from "../../Components/LegalFooter.vue";

// Reset-password page (F2.1). The token comes from the reset link;
// the email is prefilled from the link and stays editable so a typo
// in the link can be corrected.
const props = defineProps<{
    token: string;
    email: string;
    shop?: { name: string; reset_password_path: string } | null;
}>();

const form = useForm({
    token: props.token,
    email: props.email,
    password: "",
    password_confirmation: "",
});

function submit(): void {
    form.post(props.shop?.reset_password_path ?? "/reset-password", {
        onFinish: () => form.reset("password", "password_confirmation"),
    });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto max-w-md">
            <h1 class="text-2xl font-bold">{{ $t("auth.reset_heading") }}</h1>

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
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.email" class="mt-1 text-sm text-red-600">
                        {{ form.errors.email }}
                    </p>
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-slate-700">
                        {{ $t("auth.new_password") }}
                    </label>
                    <input
                        id="password"
                        v-model="form.password"
                        type="password"
                        required
                        autocomplete="new-password"
                        autofocus
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.password" class="mt-1 text-sm text-red-600">
                        {{ form.errors.password }}
                    </p>
                </div>

                <div>
                    <label
                        for="password_confirmation"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("auth.new_password_confirmation") }}
                    </label>
                    <input
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        type="password"
                        required
                        autocomplete="new-password"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.password_confirmation" class="mt-1 text-sm text-red-600">
                        {{ form.errors.password_confirmation }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("auth.reset_password") }}
                </button>
            </form>

            <LegalFooter />
        </div>
    </AppLayout>
</template>
