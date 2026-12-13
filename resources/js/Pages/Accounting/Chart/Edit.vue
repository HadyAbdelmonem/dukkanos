<script setup lang="ts">
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import SearchSelect from "../../../Components/SearchSelect.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Edit a chart account (F4.1): names and parent
// only — the code and the type are immutable.
const props = defineProps<{
    business: { id: number; name: string };
    account: {
        id: number;
        parent_id: number | null;
        code: string;
        name_ar: string;
        name_en: string | null;
        account_type: string;
        normal_balance: string;
        is_system: boolean;
        is_active: boolean;
    };
    accounts: { id: number; code: string; name_ar: string; account_type: string }[];
}>();

const form = useForm({
    name_ar: props.account.name_ar,
    name_en: props.account.name_en ?? "",
    parent_id: props.account.parent_id === null ? "" : String(props.account.parent_id),
});

const parentOptions = computed(() =>
    props.accounts
        .filter((account) => account.account_type === props.account.account_type)
        .map((account) => ({ id: account.id, label: `${account.code} — ${account.name_ar}` })),
);

function submit(): void {
    form.transform((data) => ({
        ...data,
        parent_id: data.parent_id === "" ? null : Number(data.parent_id),
    })).patch(`/businesses/${props.business.id}/accounting/chart/${props.account.id}`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{ props.account.code }} — {{ props.account.name_ar }}
                </h1>
            </div>

            <div
                class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm sm:grid-cols-2"
            >
                <p>{{ $t("accounting.chart_code") }}: {{ props.account.code }}</p>
                <p>
                    {{ $t("accounting.chart_type") }}:
                    {{ $t(`accounting.chart_type_${props.account.account_type}`) }}
                </p>
                <p>
                    {{ $t("accounting.chart_normal_balance") }}:
                    {{ $t(`accounting.chart_normal_${props.account.normal_balance}`) }}
                </p>
                <p>
                    {{
                        props.account.is_system
                            ? $t("accounting.chart_system")
                            : $t("accounting.chart_custom")
                    }}
                    —
                    {{
                        props.account.is_active
                            ? $t("accounting.chart_active")
                            : $t("accounting.chart_inactive")
                    }}
                </p>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="submit"
            >
                <div>
                    <label for="name_ar" class="block text-sm font-medium text-slate-700">
                        {{ $t("accounting.chart_name") }}
                    </label>
                    <input
                        id="name_ar"
                        v-model="form.name_ar"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <div v-if="form.errors.name_ar" class="mt-1 text-sm text-red-600">
                        {{ form.errors.name_ar }}
                    </div>
                </div>
                <div>
                    <label for="name_en" class="block text-sm font-medium text-slate-700">
                        {{ $t("accounting.chart_name_en") }}
                    </label>
                    <input
                        id="name_en"
                        v-model="form.name_en"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <div v-if="form.errors.name_en" class="mt-1 text-sm text-red-600">
                        {{ form.errors.name_en }}
                    </div>
                </div>
                <div>
                    <label for="parent_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("accounting.chart_parent") }}
                    </label>
                    <SearchSelect
                        id="parent_id"
                        v-model="form.parent_id"
                        :options="parentOptions"
                        class="mt-1"
                    />
                    <div v-if="form.errors.parent_id" class="mt-1 text-sm text-red-600">
                        {{ form.errors.parent_id }}
                    </div>
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.actions.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
