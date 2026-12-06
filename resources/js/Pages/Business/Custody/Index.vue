<script setup lang="ts">
// Custody & advances (F9.7): one row per employee with a
// custody, advance or shortage balance, the old-custody
// alerts, and the GL reconciliation. The issue forms live
// here; settling and returning happen on the custody detail.
import { computed, reactive } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

interface EmployeeRow {
    employee: { id: number; name: string };
    custody_balance: string;
    advance_balance: string;
    shortage_balance: string;
}

interface OldCustody {
    id: number;
    document_number: string;
    employee: { id: number | null; name: string | null };
    amount: string;
    remaining: string;
    issued_date: string;
    age_days: number;
}

interface EmployeeOption {
    id: number;
    name: string;
}

interface CashAccountOption {
    id: number;
    name: string;
    type: string;
}

interface CategoryOption {
    id: number;
    code: string;
    name: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    rows: EmployeeRow[];
    oldCustodies: OldCustody[];
    alertDays: number;
    reconcile: {
        custody_difference: string;
        receivables_difference: string;
    };
    employees: EmployeeOption[];
    cashAccounts: CashAccountOption[];
    expenseCategories: CategoryOption[];
    canManage: boolean;
}>();

const totalBalance = (row: EmployeeRow): string => {
    const sum =
        Number(row.custody_balance) + Number(row.advance_balance) + Number(row.shortage_balance);
    return sum.toFixed(4);
};

const reconciled = computed(
    () =>
        props.reconcile.custody_difference === "0.0000" &&
        props.reconcile.receivables_difference === "0.0000",
);

const custodyForm = useForm({
    employee_id: "",
    cash_account_id: "",
    amount: "",
    issued_date: "",
    purpose: "",
    notes: "",
});

const installments = reactive<{ due_date: string; amount: string }[]>([
    { due_date: "", amount: "" },
]);

const advanceForm = useForm<{
    employee_id: string;
    cash_account_id: string;
    amount: string;
    issued_date: string;
    installments: { due_date: string; amount: string }[];
    notes: string;
}>({
    employee_id: "",
    cash_account_id: "",
    amount: "",
    issued_date: "",
    installments,
    notes: "",
});

const addInstallment = (): void => {
    installments.push({ due_date: "", amount: "" });
};

const removeInstallment = (index: number): void => {
    if (installments.length > 1) installments.splice(index, 1);
};

const submitCustody = (): void => {
    custodyForm.post(`/businesses/${props.business.id}/custody`);
};

const submitAdvance = (): void => {
    advanceForm
        .transform((data) => ({ ...data, installments }))
        .post(`/businesses/${props.business.id}/advances`);
};
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("custody.title") }}</h1>
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/shortage-charges/create`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium"
                >
                    {{ $t("custody.charge_shortage") }}
                </a>
            </div>

            <div
                class="rounded-xl border p-4 text-sm shadow-sm"
                :class="
                    reconciled ? 'border-emerald-200 bg-emerald-50' : 'border-red-200 bg-red-50'
                "
            >
                <p class="font-medium">{{ $t("custody.reconcile") }}</p>
                <p class="mt-1">
                    {{ $t("custody.custody_difference") }}:
                    {{ props.reconcile.custody_difference }}
                </p>
                <p>
                    {{ $t("custody.receivables_difference") }}:
                    {{ props.reconcile.receivables_difference }}
                </p>
                <p class="mt-1 font-medium">
                    {{ reconciled ? $t("custody.reconciled") : $t("custody.not_reconciled") }}
                </p>
            </div>

            <div
                v-if="props.oldCustodies.length > 0"
                class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm shadow-sm"
            >
                <p class="font-medium">{{ $t("custody.old_custodies") }}</p>
                <ul class="mt-2 space-y-1">
                    <li v-for="custody in props.oldCustodies" :key="custody.id">
                        <a
                            :href="`/businesses/${props.business.id}/custody/${custody.id}`"
                            class="text-sky-700 underline"
                        >
                            {{ custody.document_number }}
                        </a>
                        ·
                        {{ custody.employee.name }} · {{ custody.remaining }} ·
                        {{ custody.age_days }}
                        {{ $t("custody.days") }}
                    </li>
                </ul>
            </div>
            <EmptyState v-else :title="$t('custody.no_old_custodies')" />

            <div class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b text-start text-xs text-slate-500">
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.employee") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.custody_balance") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.advance_balance") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.shortage_balance") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.total_balance") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in props.rows"
                            :key="row.employee.id"
                            class="border-b last:border-0"
                        >
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${props.business.id}/custody/employees/${row.employee.id}`"
                                    class="text-sky-700 underline"
                                >
                                    {{ row.employee.name }}
                                </a>
                            </td>
                            <td class="px-4 py-2">{{ row.custody_balance }}</td>
                            <td class="px-4 py-2">{{ row.advance_balance }}</td>
                            <td class="px-4 py-2">
                                {{ row.shortage_balance }}
                            </td>
                            <td class="px-4 py-2 font-medium">
                                {{ totalBalance(row) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState v-if="props.rows.length === 0" :title="$t('custody.no_employees')" />
            </div>

            <div v-if="props.canManage" class="grid gap-6 md:grid-cols-2">
                <form
                    class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-sm"
                    @submit.prevent="submitCustody"
                >
                    <h2 class="font-medium">
                        {{ $t("custody.issue_custody") }}
                    </h2>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.employee")
                        }}</label>
                        <select
                            v-model="custodyForm.employee_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        >
                            <option value="">—</option>
                            <option
                                v-for="employee in props.employees"
                                :key="employee.id"
                                :value="employee.id"
                            >
                                {{ employee.name }}
                            </option>
                        </select>
                        <p v-if="custodyForm.errors.employee_id" class="mt-1 text-xs text-red-600">
                            {{ custodyForm.errors.employee_id }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.cash_account")
                        }}</label>
                        <select
                            v-model="custodyForm.cash_account_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        >
                            <option value="">—</option>
                            <option
                                v-for="account in props.cashAccounts"
                                :key="account.id"
                                :value="account.id"
                            >
                                {{ account.name }} ({{ account.type }})
                            </option>
                        </select>
                        <p
                            v-if="custodyForm.errors.cash_account_id"
                            class="mt-1 text-xs text-red-600"
                        >
                            {{ custodyForm.errors.cash_account_id }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.amount")
                        }}</label>
                        <input
                            v-model="custodyForm.amount"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        />
                        <p v-if="custodyForm.errors.amount" class="mt-1 text-xs text-red-600">
                            {{ custodyForm.errors.amount }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.issued_date")
                        }}</label>
                        <input
                            v-model="custodyForm.issued_date"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        />
                        <p v-if="custodyForm.errors.issued_date" class="mt-1 text-xs text-red-600">
                            {{ custodyForm.errors.issued_date }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.purpose")
                        }}</label>
                        <input
                            v-model="custodyForm.purpose"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        />
                    </div>
                    <button
                        type="submit"
                        :disabled="custodyForm.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("custody.issue_custody") }}
                    </button>
                </form>

                <form
                    class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-sm"
                    @submit.prevent="submitAdvance"
                >
                    <h2 class="font-medium">
                        {{ $t("custody.issue_advance") }}
                    </h2>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.employee")
                        }}</label>
                        <select
                            v-model="advanceForm.employee_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        >
                            <option value="">—</option>
                            <option
                                v-for="employee in props.employees"
                                :key="employee.id"
                                :value="employee.id"
                            >
                                {{ employee.name }}
                            </option>
                        </select>
                        <p v-if="advanceForm.errors.employee_id" class="mt-1 text-xs text-red-600">
                            {{ advanceForm.errors.employee_id }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.cash_account")
                        }}</label>
                        <select
                            v-model="advanceForm.cash_account_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        >
                            <option value="">—</option>
                            <option
                                v-for="account in props.cashAccounts.filter(
                                    (a) => a.type === 'cashbox',
                                )"
                                :key="account.id"
                                :value="account.id"
                            >
                                {{ account.name }}
                            </option>
                        </select>
                        <p
                            v-if="advanceForm.errors.cash_account_id"
                            class="mt-1 text-xs text-red-600"
                        >
                            {{ advanceForm.errors.cash_account_id }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.amount")
                        }}</label>
                        <input
                            v-model="advanceForm.amount"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        />
                        <p v-if="advanceForm.errors.amount" class="mt-1 text-xs text-red-600">
                            {{ advanceForm.errors.amount }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.issued_date")
                        }}</label>
                        <input
                            v-model="advanceForm.issued_date"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        />
                        <p v-if="advanceForm.errors.issued_date" class="mt-1 text-xs text-red-600">
                            {{ advanceForm.errors.issued_date }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-500">
                            {{ $t("custody.installments") }}
                        </p>
                        <div
                            v-for="(installment, index) in installments"
                            :key="index"
                            class="mt-1 flex gap-2"
                        >
                            <input
                                v-model="installment.due_date"
                                type="date"
                                class="w-full rounded-lg border border-slate-300 px-2 py-1.5"
                            />
                            <input
                                v-model="installment.amount"
                                type="number"
                                step="0.0001"
                                min="0"
                                class="w-full rounded-lg border border-slate-300 px-2 py-1.5"
                            />
                            <button
                                v-if="installments.length > 1"
                                type="button"
                                class="px-2 text-red-600"
                                @click="removeInstallment(index)"
                            >
                                ×
                            </button>
                        </div>
                        <button
                            type="button"
                            class="mt-2 text-xs text-sky-700 underline"
                            @click="addInstallment"
                        >
                            +
                        </button>
                        <p v-if="advanceForm.errors.installments" class="mt-1 text-xs text-red-600">
                            {{ advanceForm.errors.installments }}
                        </p>
                    </div>
                    <button
                        type="submit"
                        :disabled="advanceForm.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("custody.issue_advance") }}
                    </button>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
