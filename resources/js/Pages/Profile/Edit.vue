<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../Layouts/AppLayout.vue";

// Profile page (F2.1): update name/email, and change password (current
// password required). Two independent forms on one page.
const props = defineProps<{
    user: { id: number; name: string; email: string };
}>();

const profileForm = useForm({
    name: props.user.name,
    email: props.user.email,
});

const passwordForm = useForm({
    current_password: "",
    password: "",
    password_confirmation: "",
});

function submitProfile(): void {
    profileForm.patch("/profile");
}

function submitPassword(): void {
    passwordForm.put("/password", {
        onSuccess: () => passwordForm.reset(),
    });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-md flex-col gap-6">
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h1 class="text-2xl font-bold">{{ $t("auth.profile") }}</h1>

                <form class="mt-4 flex flex-col gap-4" @submit.prevent="submitProfile">
                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">
                            {{ $t("auth.name") }}
                        </label>
                        <input
                            id="name"
                            v-model="profileForm.name"
                            type="text"
                            required
                            autocomplete="name"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="profileForm.errors.name" class="mt-1 text-sm text-red-600">
                            {{ profileForm.errors.name }}
                        </p>
                    </div>

                    <div>
                        <label for="email" class="block text-sm font-medium text-slate-700">
                            {{ $t("auth.email") }}
                        </label>
                        <input
                            id="email"
                            v-model="profileForm.email"
                            type="email"
                            required
                            autocomplete="email"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="profileForm.errors.email" class="mt-1 text-sm text-red-600">
                            {{ profileForm.errors.email }}
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="profileForm.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("auth.save_profile") }}
                    </button>
                </form>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("auth.change_password") }}</h2>

                <form class="mt-4 flex flex-col gap-4" @submit.prevent="submitPassword">
                    <div>
                        <label
                            for="current_password"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("auth.current_password") }}
                        </label>
                        <input
                            id="current_password"
                            v-model="passwordForm.current_password"
                            type="password"
                            required
                            autocomplete="current-password"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p
                            v-if="passwordForm.errors.current_password"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ passwordForm.errors.current_password }}
                        </p>
                    </div>

                    <div>
                        <label for="password" class="block text-sm font-medium text-slate-700">
                            {{ $t("auth.new_password") }}
                        </label>
                        <input
                            id="password"
                            v-model="passwordForm.password"
                            type="password"
                            required
                            autocomplete="new-password"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="passwordForm.errors.password" class="mt-1 text-sm text-red-600">
                            {{ passwordForm.errors.password }}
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
                            v-model="passwordForm.password_confirmation"
                            type="password"
                            required
                            autocomplete="new-password"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p
                            v-if="passwordForm.errors.password_confirmation"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ passwordForm.errors.password_confirmation }}
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="passwordForm.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("auth.change_password") }}
                    </button>
                </form>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("auth.security") }}</h2>
                <div class="mt-4 flex flex-col gap-2">
                    <a
                        href="/two-factor"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("auth.two_factor_link") }}
                    </a>
                    <a
                        href="/sessions"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("auth.sessions_link") }}
                    </a>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
