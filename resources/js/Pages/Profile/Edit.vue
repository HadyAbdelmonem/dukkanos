<script setup lang="ts">
import { computed } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import AppLayout from "../../Layouts/AppLayout.vue";

// Profile page (F2.1, reshaped Dec 2026). The avatar in the header opens
// this page: the account's own data, the two forms that change it, and
// the only sign-out button in the app — at the very end of the page.
const props = defineProps<{
    user: {
        id: number;
        name: string;
        email: string;
        created_at: string | null;
        email_verified_at: string | null;
        two_factor_enabled: boolean;
    };
    memberships: { business: string | null; status: string; roles: string[] }[];
}>();

const initial = computed(() => (props.user.name ?? "?").trim().charAt(0).toUpperCase());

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
    profileForm.patch("/profile", { preserveScroll: true });
}

function submitPassword(): void {
    passwordForm.put("/password", {
        preserveScroll: true,
        onSuccess: () => passwordForm.reset(),
    });
}

function signOut(): void {
    router.post("/logout");
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-xl flex-col gap-4">
            <!-- Who you are -->
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-5">
                <div class="flex items-center gap-3">
                    <span
                        class="grid h-14 w-14 shrink-0 place-items-center rounded-full bg-[var(--solid)] text-lg font-bold text-white"
                        aria-hidden="true"
                    >
                        {{ initial }}
                    </span>
                    <div class="min-w-0">
                        <h1 class="truncate text-xl font-bold">{{ props.user.name }}</h1>
                        <p class="truncate text-sm text-slate-600" dir="ltr">
                            {{ props.user.email }}
                        </p>
                    </div>
                </div>

                <dl class="mt-4 grid grid-cols-1 gap-2 border-t border-slate-200 pt-4 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-slate-500">{{ $t("auth.member_since") }}</dt>
                        <dd class="font-medium text-slate-900">
                            {{ $date(props.user.created_at) }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-slate-500">{{ $t("auth.email") }}</dt>
                        <dd class="font-medium text-slate-900">
                            {{
                                props.user.email_verified_at
                                    ? $t("auth.email_verified")
                                    : $t("auth.email_not_verified")
                            }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-slate-500">{{ $t("auth.two_factor_status") }}</dt>
                        <dd class="font-medium text-slate-900">
                            {{
                                props.user.two_factor_enabled
                                    ? $t("auth.enabled")
                                    : $t("auth.disabled")
                            }}
                        </dd>
                    </div>
                </dl>
            </section>

            <!-- Businesses and roles on the account -->
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("auth.my_businesses") }}</h2>
                <p v-if="props.memberships.length === 0" class="mt-2 text-sm text-slate-500">
                    {{ $t("auth.no_businesses") }}
                </p>
                <ul v-else class="mt-3 flex flex-col gap-2">
                    <li
                        v-for="(membership, index) in props.memberships"
                        :key="index"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2 text-sm"
                    >
                        <span class="font-medium text-slate-900">{{
                            membership.business ?? "—"
                        }}</span>
                        <span class="text-slate-600">
                            {{ $t("auth.roles") }}: {{ membership.roles.join("، ") || "—" }}
                        </span>
                    </li>
                </ul>
            </section>

            <!-- Editable details -->
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("auth.account_details") }}</h2>

                <form class="mt-4 flex flex-col gap-4" novalidate @submit.prevent="submitProfile">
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
                            dir="ltr"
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
                        class="rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("auth.save_profile") }}
                    </button>
                </form>
            </section>

            <!-- Password -->
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("auth.change_password") }}</h2>

                <form class="mt-4 flex flex-col gap-4" novalidate @submit.prevent="submitPassword">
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
                        class="rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("auth.change_password") }}
                    </button>
                </form>
            </section>

            <!-- Security shortcuts -->
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("auth.security") }}</h2>
                <div class="mt-3 flex flex-col gap-2">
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

            <!-- The only way out -->
            <section class="rounded-xl border border-red-200 bg-white px-4 py-4">
                <button
                    type="button"
                    class="w-full rounded-lg border border-red-300 px-4 py-2.5 text-sm font-semibold text-red-700 hover:bg-red-50"
                    @click="signOut"
                >
                    {{ $t("auth.logout") }}
                </button>
                <p class="mt-2 text-xs text-slate-500">{{ $t("auth.logout_hint") }}</p>
            </section>
        </div>
    </AppLayout>
</template>
