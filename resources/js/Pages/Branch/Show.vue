<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import AppLayout from "../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../components/ui/EmptyState.vue";

// Branch detail (F2.3): names, status, effective timezone, its
// settings, and the timezone-override form.
interface BusinessRow {
    id: number;
    name: string;
}

interface BranchRow {
    id: number;
    name_ar: string;
    name_en: string;
    status: string;
    effective_timezone: string;
}

interface BranchSetting {
    setting_key: string;
    setting_value: string | null;
}

const props = defineProps<{
    business: BusinessRow;
    branch: BranchRow;
    settings: BranchSetting[];
    allowedKeys: string[];
}>();

const settingForm = useForm({
    setting_key: props.allowedKeys[0] ?? "timezone",
    setting_value: "",
});

const archiveBranch = ref(false);

function submitSetting(): void {
    settingForm.post(`/businesses/${props.business.id}/branches/${props.branch.id}/settings`, {
        onSuccess: () => settingForm.reset("setting_value"),
    });
}

function confirmArchive(): void {
    router.post(
        `/businesses/${props.business.id}/branches/${props.branch.id}/archive`,
        {},
        { preserveScroll: true },
    );
    archiveBranch.value = false;
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-8">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h1 class="text-2xl font-bold">
                            {{ props.branch.name_ar }} · {{ props.branch.name_en }}
                        </h1>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ props.business.name }} · {{ props.branch.effective_timezone }} ·
                            {{
                                props.branch.status === "active"
                                    ? $t("business.status_active")
                                    : $t("business.status_archived")
                            }}
                        </p>
                    </div>
                    <div class="flex shrink-0 gap-2">
                        <a
                            :href="`/businesses/${props.business.id}/branches/${props.branch.id}/edit`"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        >
                            {{ $t("business.edit") }}
                        </a>
                        <button
                            v-if="props.branch.status === 'active'"
                            type="button"
                            class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="archiveBranch = true"
                        >
                            {{ $t("business.archive") }}
                        </button>
                    </div>
                </div>
            </div>

            <section>
                <h2 class="text-base font-semibold">{{ $t("business.branch_settings") }}</h2>

                <EmptyState
                    v-if="props.settings.length === 0"
                    :title="$t('business.no_branch_settings')"
                    :message="''"
                    class="mt-4"
                />

                <ul v-else class="mt-4 flex flex-col gap-2">
                    <li
                        v-for="setting in props.settings"
                        :key="setting.setting_key"
                        class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                    >
                        <span class="font-medium">{{ setting.setting_key }}</span>
                        <span class="text-slate-500">: {{ setting.setting_value ?? "—" }}</span>
                    </li>
                </ul>

                <form
                    v-if="props.allowedKeys.length > 0"
                    class="mt-4 flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                    @submit.prevent="submitSetting"
                >
                    <div>
                        <label for="setting_key" class="block text-sm font-medium text-slate-700">
                            {{ $t("business.setting_key") }}
                        </label>
                        <select
                            id="setting_key"
                            v-model="settingForm.setting_key"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option v-for="key in props.allowedKeys" :key="key" :value="key">
                                {{ key }}
                            </option>
                        </select>
                        <p v-if="settingForm.errors.setting_key" class="mt-1 text-sm text-red-600">
                            {{ settingForm.errors.setting_key }}
                        </p>
                    </div>
                    <div>
                        <label for="setting_value" class="block text-sm font-medium text-slate-700">
                            {{ $t("business.setting_value") }}
                        </label>
                        <input
                            id="setting_value"
                            v-model="settingForm.setting_value"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p
                            v-if="settingForm.errors.setting_value"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ settingForm.errors.setting_value }}
                        </p>
                    </div>
                    <button
                        type="submit"
                        :disabled="settingForm.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("business.set_setting") }}
                    </button>
                </form>
            </section>

            <a
                :href="`/businesses/${props.business.id}`"
                class="text-sm font-medium text-slate-700 hover:underline"
            >
                {{ $t("business.back_to_business") }}
            </a>
        </div>

        <ConfirmDialog
            :open="archiveBranch"
            :title="$t('business.archive')"
            :message="$t('business.archive_branch_confirm')"
            :confirm-label="$t('business.archive')"
            @confirm="confirmArchive"
            @cancel="archiveBranch = false"
        />
    </AppLayout>
</template>
