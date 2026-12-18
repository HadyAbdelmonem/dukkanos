<script setup lang="ts">
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import { useFocusFirstError } from "../../../composables/useFocusFirstError";
import FieldError from "../../../Components/FieldError.vue";
import SearchSelect from "../../../Components/SearchSelect.vue";
import DateField from "../../../Components/DateField.vue";
import { businessToday } from "../../../utils/today";

// Create an expense (F9.3): the form asks for the category, the
// incurred date, the total and the tax from the receipt. Creating
// accrues at once (Dr category / Cr expense_payables); the
// optional pay-now block settles it from one explicit account in
// the same transaction.
const props = defineProps<{
    business: { id: number; name: string; currency: string };
    categories: { id: number; code: string; name_ar: string; name_en: string }[];
    branches: { id: number; name_ar: string }[];
    defaultBranchId?: number | null;
    suppliers: { id: number; name: string }[];
    payAccounts: { id: number; name_ar: string; name_en: string; currency: string; type: string }[];
    projects?: { id: number; code: string; name: string }[];
}>();

const form = useForm({
    gl_account_id: "",
    branch_id:
        props.defaultBranchId !== null && props.defaultBranchId !== undefined
            ? String(props.defaultBranchId)
            : "",
    supplier_id: "",
    project_id: "",
    attachment: null as File | null,
    total_amount: "",
    tax_amount: "",
    incurred_at: businessToday(),
    notes: "",
    pay_now_enabled: false,
    pay_now: {
        cash_account_id: "",
        amount: "",
    },
});

const showPayNow = computed(() => form.pay_now_enabled);

// Explained live net: total − tax (the accrual splits these).
const netAmount = computed(() => (Number(form.total_amount) || 0) - (Number(form.tax_amount) || 0));
const categoryOptions = computed(() =>
    props.categories.map((category) => ({
        id: String(category.id),
        label: `${category.code} · ${category.name_ar}`,
    })),
);
const supplierOptions = computed(() =>
    props.suppliers.map((supplier) => ({ id: String(supplier.id), label: supplier.name })),
);
const projectOptions = computed(() =>
    (props.projects ?? []).map((project) => ({
        id: String(project.id),
        label: `${project.code} · ${project.name}`,
    })),
);

const { focusFirstError } = useFocusFirstError();

function submit() {
    form.transform((data) => ({
        gl_account_id: data.gl_account_id === "" ? null : Number(data.gl_account_id),
        branch_id: data.branch_id === "" ? null : Number(data.branch_id),
        supplier_id: data.supplier_id === "" ? null : Number(data.supplier_id),
        project_id: data.project_id === "" ? null : Number(data.project_id),
        attachment: data.attachment,
        total_amount: data.total_amount,
        tax_amount: data.tax_amount === "" ? null : data.tax_amount,
        incurred_at: data.incurred_at,
        notes: data.notes === "" ? null : data.notes,
        pay_now: data.pay_now_enabled
            ? {
                  cash_account_id: Number(data.pay_now.cash_account_id),
                  amount: data.pay_now.amount,
              }
            : null,
    })).post(`/businesses/${props.business.id}/expenses`, {
        forceFormData: true,
        onError: focusFirstError,
    });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("expenses.new_expense") }}</h1>
            </div>

            <form
                novalidate
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                @submit.prevent="submit"
            >
                <div>
                    <label for="gl_account_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("expenses.category") }}
                    </label>
                    <SearchSelect
                        id="gl_account_id"
                        v-model="form.gl_account_id"
                        :options="categoryOptions"
                        class="mt-1"
                    />
                    <p v-if="form.errors.gl_account_id" class="mt-1 text-xs text-red-600">
                        {{ form.errors.gl_account_id }}
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="branch_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("expenses.branch") }}
                        </label>
                        <select
                            id="branch_id"
                            v-model="form.branch_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">—</option>
                            <option
                                v-for="branch in props.branches"
                                :key="branch.id"
                                :value="branch.id"
                            >
                                {{ branch.name_ar }}
                            </option>
                        </select>
                        <FieldError :message="form.errors.branch_id" />
                    </div>
                    <div>
                        <label for="supplier_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("expenses.supplier") }}
                        </label>
                        <SearchSelect
                            id="supplier_id"
                            v-model="form.supplier_id"
                            :options="supplierOptions"
                            class="mt-1"
                        />
                        <FieldError :message="form.errors.supplier_id" />
                    </div>
                </div>

                <div v-if="(props.projects ?? []).length > 0">
                    <label for="project_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("expenses.project") }}
                    </label>
                    <SearchSelect
                        id="project_id"
                        v-model="form.project_id"
                        :options="projectOptions"
                        class="mt-1"
                    />
                    <FieldError :message="form.errors.project_id" />
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label for="total_amount" class="block text-sm font-medium text-slate-700">
                            {{ $t("expenses.total_amount") }} ({{ props.business.currency }})
                        </label>
                        <input
                            id="total_amount"
                            v-model="form.total_amount"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.total_amount" class="mt-1 text-xs text-red-600">
                            {{ form.errors.total_amount }}
                        </p>
                    </div>
                    <div>
                        <label for="tax_amount" class="block text-sm font-medium text-slate-700">
                            {{ $t("expenses.tax_amount") }}
                        </label>
                        <input
                            id="tax_amount"
                            v-model="form.tax_amount"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.tax_amount" class="mt-1 text-xs text-red-600">
                            {{ form.errors.tax_amount }}
                        </p>
                    </div>
                    <div>
                        <label for="incurred_at" class="block text-sm font-medium text-slate-700">
                            {{ $t("expenses.incurred_at") }}
                        </label>
                        <DateField id="incurred_at" v-model="form.incurred_at" class="w-full" />
                        <p v-if="form.errors.incurred_at" class="mt-1 text-xs text-red-600">
                            {{ $datetime(form.errors.incurred_at) }}
                        </p>
                    </div>
                </div>

                <p class="text-sm text-slate-600">
                    {{ $t("expenses.net_explained") }}: {{ netAmount.toFixed(2) }}
                    {{ props.business.currency }}
                </p>

                <div>
                    <label for="notes" class="block text-sm font-medium text-slate-700">
                        {{ $t("expenses.notes") }}
                    </label>
                    <textarea
                        id="notes"
                        v-model="form.notes"
                        rows="2"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="form.errors.notes" />
                </div>

                <div>
                    <label for="attachment" class="block text-sm font-medium text-slate-700">
                        {{ $t("expenses.attachment") }}
                    </label>
                    <input
                        id="attachment"
                        type="file"
                        class="mt-1 w-full text-sm"
                        @change="
                            (event) => {
                                const target = event.target as HTMLInputElement;
                                form.attachment = target.files?.[0] ?? null;
                            }
                        "
                    />
                    <FieldError :message="form.errors.attachment" />
                </div>

                <div class="rounded-lg border border-slate-200 p-3">
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input v-model="form.pay_now_enabled" type="checkbox" />
                        {{ $t("expenses.pay_now") }}
                    </label>
                    <div v-if="showPayNow" class="mt-3 grid grid-cols-2 gap-3">
                        <div>
                            <label
                                for="pay_account"
                                class="block text-sm font-medium text-slate-700"
                            >
                                {{ $t("expenses.cash_account") }}
                            </label>
                            <select
                                id="pay_account"
                                v-model="form.pay_now.cash_account_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option value="" disabled>—</option>
                                <option
                                    v-for="account in props.payAccounts"
                                    :key="account.id"
                                    :value="account.id"
                                >
                                    {{ account.name_ar }} · {{ account.currency }}
                                </option>
                            </select>
                            <FieldError :message="form.errors['pay_now.cash_account_id']" />
                        </div>
                        <div>
                            <label
                                for="pay_amount"
                                class="block text-sm font-medium text-slate-700"
                            >
                                {{ $t("expenses.amount") }}
                            </label>
                            <input
                                id="pay_amount"
                                v-model="form.pay_now.amount"
                                type="number"
                                step="0.0001"
                                min="0"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>
                    </div>
                    <p v-if="form.errors['pay_now.amount']" class="mt-1 text-xs text-red-600">
                        {{ form.errors["pay_now.amount"] }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
