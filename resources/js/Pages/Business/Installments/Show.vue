<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import { ref } from "vue";

interface InstallmentPlan {
    id: number;
    customer_name: string;
    customer_phone: string | null;
    document_number: string;
    currency: string;
    exchange_rate: string;
    invoice_total: string;
    down_payment_amount: string;
    total_amount: string;
    remaining_amount: string;
    installment_count: number;
    interval: string;
    start_date: string;
    late_fee_percent: string;
    late_fee_grace_days: number;
    status: string;
    restructure_count: number;
    guarantor_name: string | null;
    guarantor_phone: string | null;
    guarantor_national_id: string | null;
    notes: string | null;
}

interface InstallmentRow {
    id: number;
    number: number;
    due_date: string;
    amount: string;
    fee_amount: string;
    waived_fee_amount: string;
    paid_amount: string;
    outstanding_amount: string;
    status: string;
    paid_at: string | null;
}

interface PaymentMethod {
    id: number;
    name: string;
    code: string;
}

interface CashAccount {
    id: number;
    name_ar: string;
    currency: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    plan: InstallmentPlan;
    rows: InstallmentRow[];
    paymentMethods: PaymentMethod[];
    cashAccounts: CashAccount[];
}>();

const settleForm = useForm({
    payment_method_id: props.paymentMethods[0]?.id ?? null,
    cash_account_id: props.cashAccounts[0]?.id ?? null,
});

const restructureForm = useForm({
    installment_count: props.plan.installment_count,
    interval: props.plan.interval,
    start_date: "",
    notes: "",
});

const restructureOpen = ref(false);

function settle(): void {
    settleForm.post(`/businesses/${props.business.id}/installments/${props.plan.id}/settle`);
}

function restructure(): void {
    restructureForm.patch(
        `/businesses/${props.business.id}/installments/${props.plan.id}/restructure`,
    );
}

function cancel(): void {
    useForm({}).patch(`/businesses/${props.business.id}/installments/${props.plan.id}/cancel`);
}

function assess(rowId: number): void {
    useForm({}).post(
        `/businesses/${props.business.id}/installments/${props.plan.id}/rows/${rowId}/assess`,
    );
}

function waive(rowId: number): void {
    useForm({}).post(
        `/businesses/${props.business.id}/installments/${props.plan.id}/rows/${rowId}/waive`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">
                    {{ props.plan.customer_name }} — {{ props.plan.document_number }}
                </h1>
                <Link
                    :href="`/businesses/${props.business.id}/installments/${props.plan.id}/contract`"
                    class="rounded bg-slate-900 px-3 py-2 text-sm text-white"
                >
                    {{ $t("installments.print_contract") }}
                </Link>
            </div>

            <div
                class="flex flex-col gap-1 rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm"
            >
                <p>{{ $t("installments.invoice") }}: {{ props.plan.document_number }}</p>
                <p>
                    {{ $t("installments.total") }}: {{ props.plan.invoice_total }}
                    {{ props.plan.currency }}
                </p>
                <p>
                    {{ $t("installments.down_payment") }}: {{ props.plan.down_payment_amount }}
                    {{ props.plan.currency }}
                </p>
                <p>
                    {{ $t("installments.total") }}: {{ props.plan.total_amount }}
                    {{ props.plan.currency }}
                </p>
                <p>
                    {{ $t("installments.remaining") }}: {{ props.plan.remaining_amount }}
                    {{ props.plan.currency }}
                </p>
                <p>{{ $t("installments.status") }}: {{ props.plan.status }}</p>
                <p>
                    {{ $t("installments.late_fee_policy") }}: {{ props.plan.late_fee_percent }}% —
                    {{ props.plan.late_fee_grace_days }}
                </p>
                <p v-if="props.plan.guarantor_name">
                    {{ $t("installments.guarantor") }}: {{ props.plan.guarantor_name }}
                    <span v-if="props.plan.guarantor_phone"
                        >({{ props.plan.guarantor_phone }})</span
                    >
                </p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">#</th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.due_date") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.amount") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.fee") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.paid") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.outstanding") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in props.rows"
                            :key="row.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">{{ row.number }}</td>
                            <td class="px-4 py-2">{{ row.due_date }}</td>
                            <td class="px-4 py-2">{{ row.amount }}</td>
                            <td class="px-4 py-2">{{ row.fee_amount }}</td>
                            <td class="px-4 py-2">{{ row.paid_amount }}</td>
                            <td class="px-4 py-2">{{ row.outstanding_amount }}</td>
                            <td class="px-4 py-2">{{ row.status }}</td>
                            <td class="px-4 py-2">
                                <button
                                    v-if="row.status === 'overdue' && row.fee_amount === '0.0000'"
                                    type="button"
                                    class="text-sm text-sky-700"
                                    @click="assess(row.id)"
                                >
                                    {{ $t("installments.assess_fee") }}
                                </button>
                                <button
                                    v-if="
                                        parseFloat(row.fee_amount) >
                                        parseFloat(row.waived_fee_amount)
                                    "
                                    type="button"
                                    class="text-sm text-sky-700"
                                    @click="waive(row.id)"
                                >
                                    {{ $t("installments.waive_fee") }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="props.plan.status === 'active'" class="flex flex-wrap gap-4">
                <form
                    class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3"
                    @submit.prevent="settle"
                >
                    <select
                        v-model="settleForm.payment_method_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="method in props.paymentMethods"
                            :key="method.id"
                            :value="method.id"
                        >
                            {{ method.name }}
                        </option>
                    </select>
                    <select
                        v-model="settleForm.cash_account_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="account in props.cashAccounts"
                            :key="account.id"
                            :value="account.id"
                        >
                            {{ account.name_ar }}
                        </option>
                    </select>
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("installments.settle") }}
                    </button>
                </form>

                <button
                    type="button"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="restructureOpen = !restructureOpen"
                >
                    {{ $t("installments.restructure") }}
                </button>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="cancel"
                >
                    {{ $t("installments.cancel") }}
                </button>
            </div>

            <form
                v-if="restructureOpen && props.plan.status === 'active'"
                class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="restructure"
            >
                <label class="flex items-center gap-2">
                    {{ $t("installments.installment_count") }}
                    <input
                        v-model.number="restructureForm.installment_count"
                        type="number"
                        min="2"
                        max="120"
                        class="w-24 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex items-center gap-2">
                    {{ $t("installments.interval") }}
                    <select
                        v-model="restructureForm.interval"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="monthly">{{ $t("installments.interval_monthly") }}</option>
                        <option value="weekly">{{ $t("installments.interval_weekly") }}</option>
                    </select>
                </label>
                <label class="flex items-center gap-2">
                    {{ $t("installments.start_date") }}
                    <input
                        v-model="restructureForm.start_date"
                        type="date"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("installments.restructure") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
