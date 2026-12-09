<script setup lang="ts">
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import SearchSelect from "../../../Components/SearchSelect.vue";

// One system-role mapping row (F4.2): a dropdown
// of the business's active accounts and a save
// button. Clearing the dropdown removes the
// mapping.
const props = defineProps<{
    businessId: number;
    role: {
        key: string;
        group: string;
        name_ar: string;
        name_en: string | null;
        allowed_types: string[];
        gl_account_id: number | null;
    };
    accounts: {
        id: number;
        code: string;
        name_ar: string;
        account_type: string;
        is_active: boolean;
    }[];
}>();

const form = useForm({
    gl_account_id: props.role.gl_account_id === null ? "" : String(props.role.gl_account_id),
});

// Only accounts whose type this role allows (backend rejects
// incompatible types) — plus the currently mapped account so
// it stays visible even if it later became incompatible.
const options = computed(() =>
    props.accounts
        .filter(
            (account) =>
                account.is_active &&
                (props.role.allowed_types.includes(account.account_type) ||
                    account.id === props.role.gl_account_id),
        )
        .map((account) => ({
            id: account.id,
            label: `${account.code} — ${account.name_ar}`,
        })),
);

function submit(): void {
    form.transform((data) => ({
        gl_account_id: data.gl_account_id === "" ? null : Number(data.gl_account_id),
    })).patch(`/businesses/${props.businessId}/accounting/mappings/${props.role.key}`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <form
        class="flex flex-col gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3"
        @submit.prevent="submit"
    >
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-4">
            <span class="text-sm font-medium text-slate-900 sm:w-56 sm:shrink-0">
                {{ props.role.name_ar }}
                <span v-if="props.role.name_en" class="block text-xs font-normal text-slate-500">
                    {{ props.role.name_en }}
                </span>
                <span
                    v-if="props.role.gl_account_id === null"
                    class="mt-1 inline-block rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800"
                >
                    {{ $t("accounting.mapping_unmapped") }}
                </span>
            </span>
            <SearchSelect
                v-model="form.gl_account_id"
                :options="options"
                class="w-full sm:flex-1"
            />
            <button
                type="submit"
                :disabled="form.processing"
                class="shrink-0 self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50 sm:self-auto"
            >
                {{ $t("app.actions.save") }}
            </button>
        </div>
        <div v-if="form.errors.gl_account_id" class="text-sm text-red-600">
            {{ form.errors.gl_account_id }}
        </div>
    </form>
</template>
