<script setup lang="ts">
import { Head, useForm } from "@inertiajs/vue3";
import { computed } from "vue";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../Layouts/AppLayout.vue";

// Invitation acceptance (Phase 19, F19.3): shop, invited email
// (read-only) and role up front; set-password for a new account,
// sign-in + confirm for an existing one. Every dead-link state
// (invalid/expired/revoked/replaced/accepted/suspended) shows
// its own honest message — no silent redirect to login.
const props = defineProps<{
    state: string;
    shop: { name: string; address: string | null } | null;
    email: string | null;
    name: string | null;
    roleLabel: string | null;
    expiresAt: string | null;
    existingAccount: boolean;
    signedInEmail: string | null;
    acceptPath: string;
    loginPath: string;
}>();

const form = useForm({
    email: props.email ?? "",
    name: props.name ?? "",
    password: "",
    password_confirmation: "",
});

const isPending = computed(() => props.state === "pending");
const wrongAccount = computed(
    () =>
        props.signedInEmail !== null &&
        props.email !== null &&
        props.signedInEmail.toLowerCase() !== props.email.toLowerCase(),
);
const canConfirmExisting = computed(
    () => props.existingAccount && props.signedInEmail !== null && !wrongAccount.value,
);

const stateMessage = computed(() => {
    switch (props.state) {
        case "invalid":
            return trans("members.invitation_invalid");
        case "expired":
            return trans("members.invitation_expired");
        case "revoked":
            return trans("members.invitation_revoked");
        case "replaced":
            return trans("members.invitation_replaced");
        case "accepted":
            return trans("members.invitation_accepted");
        case "suspended":
            return trans("platform.shop_suspended_message");
        default:
            return "";
    }
});

const invitationError = computed(
    () => (form.errors as Record<string, string | undefined>).invitation,
);

function submit(): void {
    form.post(props.acceptPath, {
        onFinish: () => form.reset("password", "password_confirmation"),
    });
}
</script>

<template>
    <Head :title="$t('members.accept_heading', { shop: shop?.name ?? 'Dukkan' })" />

    <AppLayout>
        <div class="mx-auto max-w-md">
            <p class="text-sm font-semibold text-slate-500">Dukkan</p>
            <h1 class="mt-1 text-2xl font-bold">
                {{ $t("members.accept_heading", { shop: shop?.name ?? "Dukkan" }) }}
            </h1>

            <div
                v-if="!isPending"
                class="mt-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-4 text-sm text-amber-900"
            >
                <p>{{ stateMessage }}</p>
                <p class="mt-2">{{ $t("members.ask_owner_new_invitation") }}</p>
            </div>

            <template v-else>
                <p class="mt-2 text-sm text-slate-500">
                    {{
                        existingAccount
                            ? $t("members.accept_intro_existing", { role: roleLabel ?? "" })
                            : $t("members.accept_intro_new")
                    }}
                </p>

                <dl
                    class="mt-4 flex flex-col gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("members.email") }}</dt>
                        <dd class="font-medium" dir="ltr">{{ email }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("members.accept_role") }}</dt>
                        <dd class="font-medium">{{ roleLabel }}</dd>
                    </div>
                    <div v-if="expiresAt" class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("members.expires_at") }}</dt>
                        <dd class="font-medium">{{ $datetime(expiresAt) }}</dd>
                    </div>
                </dl>

                <p v-if="invitationError" class="mt-4 text-sm text-red-600">
                    {{ invitationError }}
                </p>
                <p v-if="wrongAccount" class="mt-4 text-sm text-red-600">
                    {{ $t("members.invitation_wrong_email") }}
                    <span class="block text-slate-500">
                        {{ $t("members.signed_in_as", { email: signedInEmail ?? "" }) }}
                    </span>
                </p>

                <!-- Existing account, guest: sign in first, then
                     this page confirms the join. -->
                <a
                    v-if="existingAccount && signedInEmail === null"
                    :href="loginPath"
                    class="mt-6 block rounded-lg bg-slate-900 px-4 py-2 text-center text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("members.sign_in_to_accept") }}
                </a>

                <form
                    v-else-if="!wrongAccount"
                    class="mt-6 flex flex-col gap-4"
                    novalidate
                    @submit.prevent="submit"
                >
                    <div v-if="!existingAccount">
                        <label for="name" class="block text-sm font-medium text-slate-700">
                            {{ $t("members.your_name") }}
                        </label>
                        <input
                            id="name"
                            v-model="form.name"
                            type="text"
                            required
                            autocomplete="name"
                            :readonly="name !== null && name !== ''"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.name" class="mt-1 text-sm text-red-600">
                            {{ form.errors.name }}
                        </p>
                    </div>

                    <template v-if="!existingAccount">
                        <p class="text-xs text-slate-500">
                            {{ $t("members.password_policy_hint") }}
                        </p>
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
                        </div>
                    </template>

                    <p v-if="form.errors.email" class="text-sm text-red-600">
                        {{ form.errors.email }}
                    </p>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{
                            canConfirmExisting
                                ? $t("members.confirm_join")
                                : $t("members.set_password")
                        }}
                    </button>
                </form>
            </template>
        </div>
    </AppLayout>
</template>
