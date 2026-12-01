<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../Layouts/AppLayout.vue";

// Login page (F2.1). Validation errors (wrong credentials, throttling)
// come back on the `email` field from the backend.
const form = useForm({
    email: "",
    password: "",
    remember: false,
});

function submit(): void {
    form.post("/login", {
        onFinish: () => form.reset("password"),
    });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto max-w-md">
            <h1 class="text-2xl font-bold">{{ $t("auth.login_heading") }}</h1>

            <form class="mt-6 flex flex-col gap-4" @submit.prevent="submit">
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

                <div>
                    <label for="password" class="block text-sm font-medium text-slate-700">
                        {{ $t("auth.password_label") }}
                    </label>
                    <input
                        id="password"
                        v-model="form.password"
                        type="password"
                        required
                        autocomplete="current-password"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.password" class="mt-1 text-sm text-red-600">
                        {{ form.errors.password }}
                    </p>
                </div>

                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <input v-model="form.remember" type="checkbox" class="h-4 w-4" />
                    {{ $t("auth.remember_me") }}
                </label>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("auth.login") }}
                </button>
            </form>

            <a href="/forgot-password" class="mt-4 inline-block text-sm text-slate-600 underline">
                {{ $t("auth.forgot_password") }}
            </a>
        </div>
    </AppLayout>
</template>
