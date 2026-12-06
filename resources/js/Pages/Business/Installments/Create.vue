<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

interface PostedInvoice {
    id: number;
    document_number: string;
    customer_name: string;
    currency: string;
    total_amount: string;
    outstanding_amount: string;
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
    invoices: PostedInvoice[];
    paymentMethods: PaymentMethod[];
    cashAccounts: CashAccount[];
    lateFeePercent: string;
    lateFeeGraceDays: number;
}>();

const form = useForm({
    sales_invoice_id: props.invoices[0]?.id ?? 0,
    down_payment_amount: "0",
    payment_method_id: props.paymentMethods[0]?.id ?? null,
    cash_account_id: props.cashAccounts[0]?.id ?? null,
    installment_count: 6,
    interval: "monthly",
    start_date: "",
    guarantor_name: "",
    guarantor_phone: "",
    guarantor_national_id: "",
    notes: "",
});

function submit(): void {
    form.post(`/businesses/${props.business.id}/installments`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("installments.create") }}</h1>
            </div>

            <p class="text-sm text-slate-500">
                {{ $t("installments.late_fee_policy") }}: {{ props.lateFeePercent }}% —
                {{ props.lateFeeGraceDays }} {{ $t("installments.late_fee_grace_days") }}
            </p>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <label class="flex flex-col gap-1">
                    {{ $t("installments.invoice") }}
                    <select
                        v-model="form.sales_invoice_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="invoice in props.invoices"
                            :key="invoice.id"
                            :value="invoice.id"
                        >
                            {{ invoice.document_number }} — {{ invoice.customer_name }} —
                            {{ invoice.outstanding_amount }} {{ invoice.currency }}
                        </option>
                    </select>
                </label>
                <label class="flex items-center gap-2">
                    {{ $t("installments.down_payment") }}
                    <input
                        v-model="form.down_payment_amount"
                        type="text"
                        inputmode="decimal"
                        class="w-28 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex items-center gap-2">
                    {{ $t("installments.payment_method") }}
                    <select
                        v-model="form.payment_method_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option :value="null">—</option>
                        <option
                            v-for="method in props.paymentMethods"
                            :key="method.id"
                            :value="method.id"
                        >
                            {{ method.name }}
                        </option>
                    </select>
                </label>
                <label class="flex items-center gap-2">
                    {{ $t("installments.cash_account") }}
                    <select
                        v-model="form.cash_account_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option :value="null">—</option>
                        <option
                            v-for="account in props.cashAccounts"
                            :key="account.id"
                            :value="account.id"
                        >
                            {{ account.name_ar }} ({{ account.currency }})
                        </option>
                    </select>
                </label>
                <label class="flex items-center gap-2">
                    {{ $t("installments.installment_count") }}
                    <input
                        v-model.number="form.installment_count"
                        type="number"
                        min="2"
                        max="120"
                        class="w-24 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex items-center gap-2">
                    {{ $t("installments.interval") }}
                    <select
                        v-model="form.interval"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="monthly">{{ $t("installments.interval_monthly") }}</option>
                        <option value="weekly">{{ $t("installments.interval_weekly") }}</option>
                    </select>
                </label>
                <label class="flex items-center gap-2">
                    {{ $t("installments.start_date") }}
                    <input
                        v-model="form.start_date"
                        type="date"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.guarantor_name") }}
                    <input
                        v-model="form.guarantor_name"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.guarantor_phone") }}
                    <input
                        v-model="form.guarantor_phone"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.guarantor_national_id") }}
                    <input
                        v-model="form.guarantor_national_id"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("installments.notes") }}
                    <textarea
                        v-model="form.notes"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>

                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("installments.create") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
