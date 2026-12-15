<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import SalesFormErrors from "../../Components/Sales/SalesFormErrors.vue";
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
    label: string;
    setting_value: string | null;
}

interface SettingDefinition {
    key: string;
    type: string;
    label: string;
    hint: string | null;
    options: { value: string; label: string }[];
}

const props = defineProps<{
    business: BusinessRow;
    branch: BranchRow;
    settings: BranchSetting[];
    allowedKeys: string[];
    canEditBranch: boolean;
    canArchiveBranch: boolean;
    canUnarchiveBranch: boolean;
    settingDefinitions: SettingDefinition[];
}>();

// One typed form per registered setting definition (Arabic label,
// hint and select/number/checkbox/text input from the backend).
function formFor(definition: SettingDefinition) {
    const current = props.settings.find((setting) => setting.setting_key === definition.key);
    return useForm({
        setting_key: definition.key,
        setting_value:
            definition.type === "boolean"
                ? current?.setting_value === "1"
                : (current?.setting_value ?? ""),
    });
}

const settingForms = new Map(
    props.settingDefinitions.map((definition) => [definition.key, formFor(definition)]),
);

const archiveBranch = ref(false);
const statusForm = useForm({});

function submitSetting(key: string): void {
    settingForms
        .get(key)
        ?.post(`/businesses/${props.business.id}/branches/${props.branch.id}/settings`, {
            preserveScroll: true,
        });
}

function unarchive(): void {
    if (props.canUnarchiveBranch && !statusForm.processing) {
        statusForm.post(`/businesses/${props.business.id}/branches/${props.branch.id}/unarchive`, {
            preserveScroll: true,
        });
    }
}

function confirmArchive(): void {
    if (props.canArchiveBranch && !statusForm.processing) {
        statusForm.post(`/businesses/${props.business.id}/branches/${props.branch.id}/archive`, {
            preserveScroll: true,
        });
    }
    archiveBranch.value = false;
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-8">
            <SalesFormErrors :errors="statusForm.errors" />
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
                            v-if="props.canEditBranch"
                            :href="`/businesses/${props.business.id}/branches/${props.branch.id}/edit`"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        >
                            {{ $t("business.edit") }}
                        </a>
                        <button
                            v-if="props.canArchiveBranch && props.branch.status === 'active'"
                            type="button"
                            :disabled="statusForm.processing"
                            class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="archiveBranch = true"
                        >
                            {{ $t("business.archive") }}
                        </button>
                        <button
                            v-if="props.canUnarchiveBranch && props.branch.status === 'archived'"
                            type="button"
                            :disabled="statusForm.processing"
                            class="rounded-lg border border-emerald-300 px-3 py-1.5 text-sm font-medium text-emerald-700 hover:bg-emerald-50"
                            @click="unarchive"
                        >
                            {{ $t("business.unarchive") }}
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
                        <span class="font-medium">{{ setting.label }}</span>
                        <span class="text-slate-500">: {{ setting.setting_value ?? "—" }}</span>
                    </li>
                </ul>

                <form
                    v-for="definition in props.settingDefinitions"
                    :key="definition.key"
                    class="mt-4 flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                    @submit.prevent="submitSetting(definition.key)"
                >
                    <div>
                        <label
                            :for="`setting-${definition.key}`"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ definition.label }}
                        </label>
                        <select
                            v-if="definition.type === 'select'"
                            :id="`setting-${definition.key}`"
                            v-model="settingForms.get(definition.key)!.setting_value"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("business.branch_setting_inherit") }}</option>
                            <option
                                v-for="option in definition.options"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                        <input
                            v-else-if="definition.type === 'number'"
                            :id="`setting-${definition.key}`"
                            v-model="settingForms.get(definition.key)!.setting_value"
                            type="number"
                            step="any"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <input
                            v-else-if="definition.type === 'boolean'"
                            :id="`setting-${definition.key}`"
                            v-model="settingForms.get(definition.key)!.setting_value"
                            type="checkbox"
                            class="mt-1 h-4 w-4 rounded border-slate-300"
                        />
                        <input
                            v-else
                            :id="`setting-${definition.key}`"
                            v-model="settingForms.get(definition.key)!.setting_value"
                            type="text"
                            maxlength="255"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="definition.hint" class="mt-1 text-xs text-slate-500">
                            {{ definition.hint }}
                        </p>
                        <p
                            v-if="settingForms.get(definition.key)!.errors.setting_value"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ settingForms.get(definition.key)!.errors.setting_value }}
                        </p>
                        <p
                            v-if="settingForms.get(definition.key)!.errors.setting_key"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ settingForms.get(definition.key)!.errors.setting_key }}
                        </p>
                    </div>
                    <button
                        type="submit"
                        :disabled="settingForms.get(definition.key)!.processing"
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
