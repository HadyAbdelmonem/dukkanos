<script setup lang="ts">
import { computed, watch } from "vue";
import { useForm } from "@inertiajs/vue3";
import SearchSelect from "../../../Components/SearchSelect.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import { useFocusFirstError } from "../../../composables/useFocusFirstError";

// Create a custom chart account (F4.1): the code
// is immutable once created, and a parent must
// have the same account type.
const props = defineProps<{
    business: { id: number; name: string };
    accounts: { id: number; code: string; name_ar: string; account_type: string }[];
    types: string[];
    normalBalances: string[];
}>();

const form = useForm({
    code: "",
    name_ar: "",
    name_en: "",
    account_type: "asset",
    normal_balance: "debit",
    parent_id: "",
});

// Parent must share the account type (backend enforces it):
// only offer same-type parents, with live search.
const parentOptions = computed(() =>
    props.accounts
        .filter((account) => account.account_type === form.account_type)
        .map((account) => ({ id: account.id, label: `${account.code} — ${account.name_ar}` })),
);

watch(
    () => form.account_type,
    () => {
        if (
            form.parent_id !== "" &&
            !parentOptions.value.some((option) => String(option.id) === String(form.parent_id))
        ) {
            form.parent_id = "";
        }
    },
);

const { focusFirstError } = useFocusFirstError();

function submit(): void {
    form.transform((data) => ({
        ...data,
        parent_id: data.parent_id === "" ? null : Number(data.parent_id),
    })).post(`/businesses/${props.business.id}/accounting/chart`, {
        preserveScroll: true,
        onError: focusFirstError,
    });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("accounting.chart_account") }}</h1>
            </div>

            <form
                novalidate
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="code" class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.chart_code") }}
                        </label>
                        <input
                            id="code"
                            v-model="form.code"
                            type="text"
                            inputmode="numeric"
                            maxlength="4"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $t("accounting.chart_code_hint") }}
                        </p>
                        <div v-if="form.errors.code" class="mt-1 text-sm text-red-600">
                            {{ form.errors.code }}
                        </div>
                    </div>
                    <div>
                        <label for="name_ar" class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.chart_name") }}
                        </label>
                        <input
                            id="name_ar"
                            v-model="form.name_ar"
                            type="text"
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
                        <label for="account_type" class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.chart_type") }}
                        </label>
                        <select
                            id="account_type"
                            v-model="form.account_type"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option v-for="type in props.types" :key="type" :value="type">
                                {{ $t(`accounting.chart_type_${type}`) }}
                            </option>
                        </select>
                        <div v-if="form.errors.account_type" class="mt-1 text-sm text-red-600">
                            {{ form.errors.account_type }}
                        </div>
                    </div>
                    <div>
                        <label
                            for="normal_balance"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("accounting.chart_normal_balance") }}
                        </label>
                        <select
                            id="normal_balance"
                            v-model="form.normal_balance"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option
                                v-for="balance in props.normalBalances"
                                :key="balance"
                                :value="balance"
                            >
                                {{ $t(`accounting.chart_normal_${balance}`) }}
                            </option>
                        </select>
                        <div v-if="form.errors.normal_balance" class="mt-1 text-sm text-red-600">
                            {{ form.errors.normal_balance }}
                        </div>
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
