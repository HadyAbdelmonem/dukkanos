<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import AppLayout from "../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../components/ui/ConfirmDialog.vue";

// Manage 2FA (F2.2): status, remaining recovery codes, disable and
// regenerate — both require the current password, confirmed in a dialog.
defineProps<{
    enabled: boolean;
    confirmedAt: string | null;
    recoveryCodesRemaining: number;
}>();

const disableForm = useForm({
    current_password: "",
});

const regenerateForm = useForm({
    current_password: "",
});

const confirmDisableOpen = ref(false);
const confirmRegenerateOpen = ref(false);

function submitDisable(): void {
    disableForm.post("/two-factor/disable", {
        onFinish: () => disableForm.reset("current_password"),
    });
    confirmDisableOpen.value = false;
}

function submitRegenerate(): void {
    regenerateForm.post("/two-factor/recovery-codes", {
        onFinish: () => regenerateForm.reset("current_password"),
    });
    confirmRegenerateOpen.value = false;
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto max-w-2xl">
            <h1 class="text-2xl font-bold">{{ $t("two_factor.manage_title") }}</h1>
            <p class="mt-2 text-sm text-slate-600">{{ $t("two_factor.manage_help") }}</p>

            <div class="mt-6 rounded-xl border border-slate-200 bg-white p-4">
                <p class="text-sm font-medium text-slate-900">
                    <span
                        v-if="enabled"
                        class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                    >
                        {{ $t("two_factor.status_enabled") }}
                    </span>
                    <span
                        v-else
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                    >
                        {{ $t("two_factor.status_disabled") }}
                    </span>
                </p>
                <p v-if="enabled && confirmedAt" class="mt-2 text-sm text-slate-600">
                    {{ $t("two_factor.enabled_since") }}: {{ confirmedAt }}
                </p>
                <p v-if="enabled" class="mt-1 text-sm text-slate-600">
                    {{ $t("two_factor.recovery_codes_remaining") }}:
                    {{ recoveryCodesRemaining }}
                </p>
                <a
                    v-if="!enabled"
                    href="/two-factor/enroll"
                    class="mt-4 inline-block rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("two_factor.enroll_title") }}
                </a>
            </div>

            <template v-if="enabled">
                <div class="mt-6 rounded-xl border border-slate-200 bg-white p-4">
                    <h2 class="text-base font-semibold">{{ $t("two_factor.regenerate") }}</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ $t("two_factor.regenerate_help") }}
                    </p>
                    <form
                        class="mt-4 flex flex-col gap-3"
                        novalidate
                        @submit.prevent="confirmRegenerateOpen = true"
                    >
                        <div>
                            <label
                                for="regenerate-password"
                                class="block text-sm font-medium text-slate-700"
                            >
                                {{ $t("two_factor.current_password") }}
                            </label>
                            <input
                                id="regenerate-password"
                                v-model="regenerateForm.current_password"
                                type="password"
                                required
                                autocomplete="current-password"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                            <p
                                v-if="regenerateForm.errors.current_password"
                                class="mt-1 text-sm text-red-600"
                            >
                                {{ regenerateForm.errors.current_password }}
                            </p>
                        </div>
                        <button
                            type="submit"
                            :disabled="regenerateForm.processing"
                            class="self-start rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                        >
                            {{ $t("two_factor.regenerate") }}
                        </button>
                    </form>
                </div>

                <div class="mt-6 rounded-xl border border-red-200 bg-white p-4">
                    <h2 class="text-base font-semibold text-red-700">
                        {{ $t("two_factor.disable") }}
                    </h2>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ $t("two_factor.disable_help") }}
                    </p>
                    <form
                        class="mt-4 flex flex-col gap-3"
                        novalidate
                        @submit.prevent="confirmDisableOpen = true"
                    >
                        <div>
                            <label
                                for="disable-password"
                                class="block text-sm font-medium text-slate-700"
                            >
                                {{ $t("two_factor.current_password") }}
                            </label>
                            <input
                                id="disable-password"
                                v-model="disableForm.current_password"
                                type="password"
                                required
                                autocomplete="current-password"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                            <p
                                v-if="disableForm.errors.current_password"
                                class="mt-1 text-sm text-red-600"
                            >
                                {{ disableForm.errors.current_password }}
                            </p>
                        </div>
                        <button
                            type="submit"
                            :disabled="disableForm.processing"
                            class="self-start rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-50"
                        >
                            {{ $t("two_factor.disable") }}
                        </button>
                    </form>
                </div>
            </template>
        </div>

        <ConfirmDialog
            :open="confirmRegenerateOpen"
            :title="$t('two_factor.regenerate')"
            :message="$t('two_factor.regenerate_help')"
            @confirm="submitRegenerate"
            @cancel="confirmRegenerateOpen = false"
        />
        <ConfirmDialog
            :open="confirmDisableOpen"
            :title="$t('two_factor.disable')"
            :message="$t('two_factor.disable_confirm')"
            @confirm="submitDisable"
            @cancel="confirmDisableOpen = false"
        />
    </AppLayout>
</template>
