<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import { money, dateOnly } from "../../../Components/Sales/salesFormat";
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

const collectForm = useForm({
    amount: "",
    payment_method_id: props.paymentMethods[0]?.id ?? null,
    cash_account_id: props.cashAccounts[0]?.id ?? null,
});

const actionForm = useForm({});

const restructureOpen = ref(false);
const collectRow = ref<InstallmentRow | null>(null);
const confirmAction = ref<{
    titleKey: string;
    messageKey: string;
    run: () => void;
} | null>(null);

function askConfirm(titleKey: string, messageKey: string, run: () => void): void {
    confirmAction.value = { titleKey, messageKey, run };
}

function runConfirmed(): void {
    const action = confirmAction.value;
    confirmAction.value = null;
    action?.run();
}

function openCollect(row: InstallmentRow): void {
    collectRow.value = row;
    collectForm.clearErrors();
    collectForm.amount = row.outstanding_amount;
}

function submitCollect(): void {
    const row = collectRow.value;
    if (row === null) return;
    askConfirm("installments.collect_confirm_title", "installments.collect_confirm_message", () => {
        collectForm.post(
            `/businesses/${props.business.id}/installments/${props.plan.id}/rows/${row.id}/collect`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    collectRow.value = null;
                },
            },
        );
    });
}

function settle(): void {
    askConfirm("installments.confirm_settle_title", "installments.confirm_settle_message", () => {
        settleForm.post(`/businesses/${props.business.id}/installments/${props.plan.id}/settle`, {
            preserveScroll: true,
        });
    });
}

function restructure(): void {
    restructureForm.patch(
        `/businesses/${props.business.id}/installments/${props.plan.id}/restructure`,
        { preserveScroll: true },
    );
}

function cancel(): void {
    askConfirm("installments.confirm_cancel_title", "installments.confirm_cancel_message", () => {
        actionForm.patch(`/businesses/${props.business.id}/installments/${props.plan.id}/cancel`, {
            preserveScroll: true,
        });
    });
}

function assess(rowId: number): void {
    askConfirm("installments.confirm_assess_title", "installments.confirm_assess_message", () => {
        actionForm.post(
            `/businesses/${props.business.id}/installments/${props.plan.id}/rows/${rowId}/assess`,
            { preserveScroll: true },
        );
    });
}

function waive(rowId: number): void {
    askConfirm("installments.confirm_waive_title", "installments.confirm_waive_message", () => {
        actionForm.post(
            `/businesses/${props.business.id}/installments/${props.plan.id}/rows/${rowId}/waive`,
            { preserveScroll: true },
        );
    });
}

function planTone(status: string): string {
    if (status === "active") return "bg-emerald-100 text-emerald-800";
    if (status === "completed") return "bg-cyan-100 text-cyan-800";
    if (status === "cancelled") return "bg-red-100 text-red-800";
    return "bg-slate-100 text-slate-700";
}

function rowTone(status: string): string {
    if (status === "paid") return "bg-emerald-100 text-emerald-800";
    if (status === "overdue") return "bg-red-100 text-red-800";
    if (status === "due" || status === "partial") return "bg-amber-100 text-amber-800";
    if (status === "cancelled" || status === "restructured") return "bg-slate-200 text-slate-600";
    return "bg-slate-100 text-slate-700";
}

function isOpen(row: InstallmentRow): boolean {
    return ["pending", "due", "overdue", "partial"].includes(row.status);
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

            <SalesFormErrors
                :errors="{
                    ...collectForm.errors,
                    ...settleForm.errors,
                    ...restructureForm.errors,
                    ...actionForm.errors,
                }"
            />

            <div
                class="flex flex-col gap-1 rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm"
            >
                <p>{{ $t("installments.invoice") }}: {{ props.plan.document_number }}</p>
                <p v-if="props.plan.customer_phone">
                    {{ $t("installments.customer_phone") }}: {{ props.plan.customer_phone }}
                </p>
                <p>
                    {{ $t("installments.invoice_total") }}:
                    {{ money(props.plan.invoice_total, props.plan.currency) }}
                </p>
                <p>
                    {{ $t("installments.down_payment") }}:
                    {{ money(props.plan.down_payment_amount, props.plan.currency) }}
                </p>
                <p>
                    {{ $t("installments.plan_total") }}:
                    {{ money(props.plan.total_amount, props.plan.currency) }}
                </p>
                <p>
                    {{ $t("installments.remaining") }}:
                    {{ money(props.plan.remaining_amount, props.plan.currency) }}
                </p>
                <p>
                    {{ $t("installments.installment_count") }}: {{ props.plan.installment_count }} ·
                    {{ $t("installments.interval") }}:
                    {{ $t(`installments.interval_${props.plan.interval}`) }} ·
                    {{ $t("installments.start_date") }}:
                    {{ $date(dateOnly(props.plan.start_date)) }}
                </p>
                <p>
                    {{ $t("installments.status") }}:
                    <span
                        :class="`rounded-full px-2 py-0.5 text-xs font-medium ${planTone(props.plan.status)}`"
                    >
                        {{ $t(`installments.status_${props.plan.status}`) }}
                    </span>
                </p>
                <p>
                    {{ $t("installments.late_fee_policy") }}: {{ props.plan.late_fee_percent }}% —
                    {{ props.plan.late_fee_grace_days }}
                    {{ $t("installments.late_fee_grace_days") }}
                </p>
                <p v-if="props.plan.guarantor_name">
                    {{ $t("installments.guarantor") }}: {{ props.plan.guarantor_name }}
                    <span v-if="props.plan.guarantor_phone">
                        · {{ $t("installments.guarantor_phone") }}:
                        {{ props.plan.guarantor_phone }}
                    </span>
                    <span v-if="props.plan.guarantor_national_id">
                        · {{ $t("installments.guarantor_national_id") }}:
                        {{ props.plan.guarantor_national_id }}
                    </span>
                </p>
                <p v-if="props.plan.notes">
                    {{ $t("installments.notes") }}: {{ props.plan.notes }}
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
                            <td class="px-4 py-2">{{ $date(dateOnly(row.due_date)) }}</td>
                            <td class="px-4 py-2">{{ money(row.amount, props.plan.currency) }}</td>
                            <td class="px-4 py-2">
                                {{ money(row.fee_amount, props.plan.currency) }}
                            </td>
                            <td class="px-4 py-2">
                                {{ money(row.paid_amount, props.plan.currency) }}
                            </td>
                            <td class="px-4 py-2">
                                {{ money(row.outstanding_amount, props.plan.currency) }}
                            </td>
                            <td class="px-4 py-2">
                                <span
                                    :class="`rounded-full px-2 py-0.5 text-xs font-medium ${rowTone(row.status)}`"
                                >
                                    {{ $t(`installments.row_status_${row.status}`) }}
                                </span>
                            </td>
                            <td class="px-4 py-2">
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        v-if="props.plan.status === 'active' && isOpen(row)"
                                        type="button"
                                        class="rounded-lg bg-slate-900 px-2 py-1 text-xs font-medium text-white"
                                        @click="openCollect(row)"
                                    >
                                        {{ $t("installments.collect") }}
                                    </button>
                                    <button
                                        v-if="
                                            row.status === 'overdue' && row.fee_amount === '0.0000'
                                        "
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
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <form
                v-if="collectRow !== null && props.plan.status === 'active'"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm"
                @submit.prevent="submitCollect"
            >
                <p class="w-full font-semibold">
                    {{ $t("installments.collect") }} — {{ $t("installments.row") }}
                    {{ collectRow.number }} · {{ $t("installments.outstanding") }}:
                    {{ money(collectRow.outstanding_amount, props.plan.currency) }}
                </p>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.collect_amount") }}
                    <input
                        v-model="collectForm.amount"
                        type="text"
                        inputmode="decimal"
                        class="w-32 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="collectForm.errors.amount" class="text-sm text-red-600">
                        {{ collectForm.errors.amount }}
                    </p>
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.payment_method") }}
                    <select
                        v-model="collectForm.payment_method_id"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="method in props.paymentMethods"
                            :key="method.id"
                            :value="method.id"
                        >
                            {{ method.name }}
                        </option>
                    </select>
                    <p v-if="collectForm.errors.payment_method_id" class="text-sm text-red-600">
                        {{ collectForm.errors.payment_method_id }}
                    </p>
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.cash_account") }}
                    <select
                        v-model="collectForm.cash_account_id"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="account in props.cashAccounts"
                            :key="account.id"
                            :value="account.id"
                        >
                            {{ account.name_ar }} ({{ account.currency }})
                        </option>
                    </select>
                    <p v-if="collectForm.errors.cash_account_id" class="text-sm text-red-600">
                        {{ collectForm.errors.cash_account_id }}
                    </p>
                </label>
                <button
                    type="submit"
                    :disabled="collectForm.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("installments.collect") }}
                </button>
            </form>

            <div v-if="props.plan.status === 'active'" class="flex flex-wrap gap-4">
                <form
                    class="flex flex-wrap items-end gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                    @submit.prevent="settle"
                >
                    <label class="flex flex-col gap-1">
                        {{ $t("installments.payment_method") }}
                        <select
                            v-model="settleForm.payment_method_id"
                            class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option
                                v-for="method in props.paymentMethods"
                                :key="method.id"
                                :value="method.id"
                            >
                                {{ method.name }}
                            </option>
                        </select>
                        <p v-if="settleForm.errors.payment_method_id" class="text-sm text-red-600">
                            {{ settleForm.errors.payment_method_id }}
                        </p>
                    </label>
                    <label class="flex flex-col gap-1">
                        {{ $t("installments.cash_account") }}
                        <select
                            v-model="settleForm.cash_account_id"
                            class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option
                                v-for="account in props.cashAccounts"
                                :key="account.id"
                                :value="account.id"
                            >
                                {{ account.name_ar }} ({{ account.currency }})
                            </option>
                        </select>
                        <p v-if="settleForm.errors.cash_account_id" class="text-sm text-red-600">
                            {{ settleForm.errors.cash_account_id }}
                        </p>
                    </label>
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
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm"
                @submit.prevent="restructure"
            >
                <label class="flex flex-col gap-1">
                    {{ $t("installments.installment_count") }}
                    <input
                        v-model.number="restructureForm.installment_count"
                        type="number"
                        min="2"
                        max="120"
                        class="w-24 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="restructureForm.errors.installment_count" class="text-sm text-red-600">
                        {{ restructureForm.errors.installment_count }}
                    </p>
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.interval") }}
                    <select
                        v-model="restructureForm.interval"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="monthly">{{ $t("installments.interval_monthly") }}</option>
                        <option value="weekly">{{ $t("installments.interval_weekly") }}</option>
                    </select>
                    <p v-if="restructureForm.errors.interval" class="text-sm text-red-600">
                        {{ restructureForm.errors.interval }}
                    </p>
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.start_date") }}
                    <input
                        v-model="restructureForm.start_date"
                        type="date"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="restructureForm.errors.start_date" class="text-sm text-red-600">
                        {{ $date(restructureForm.errors.start_date) }}
                    </p>
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("installments.restructure") }}
                </button>
            </form>

            <ConfirmDialog
                :open="confirmAction !== null"
                :title="confirmAction ? $t(confirmAction.titleKey) : ''"
                :message="confirmAction ? $t(confirmAction.messageKey) : ''"
                @confirm="runConfirmed"
                @cancel="confirmAction = null"
            />
        </div>
    </AppLayout>
</template>
