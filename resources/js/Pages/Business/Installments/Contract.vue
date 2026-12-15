<script setup lang="ts">
import { money, dateOnly } from "../../../Components/Sales/salesFormat";

interface InstallmentPlan {
    id: number;
    customer_name: string;
    customer_phone: string | null;
    document_number: string;
    currency: string;
    invoice_total: string;
    posted_at: string | null;
    down_payment_amount: string;
    total_amount: string;
    installment_count: number;
    interval: string;
    start_date: string;
    late_fee_percent: string;
    late_fee_grace_days: number;
    status: string;
    guarantor_name: string | null;
    guarantor_phone: string | null;
    guarantor_national_id: string | null;
    notes: string | null;
}

interface InstallmentRow {
    number: number;
    due_date: string;
    amount: string;
    status: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    plan: InstallmentPlan;
    rows: InstallmentRow[];
    remainingAmount: string;
}>();
</script>

<template>
    <div class="mx-auto max-w-3xl space-y-6 bg-white p-8 text-slate-900">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-bold">{{ $t("installments.contract") }}</h1>
            <button
                type="button"
                class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 print:hidden"
                onclick="window.print()"
            >
                {{ $t("installments.print_contract") }}
            </button>
        </div>

        <p class="text-sm">{{ props.business.name }}</p>

        <div class="flex flex-col gap-1 text-sm">
            <p>{{ $t("installments.customer") }}: {{ props.plan.customer_name }}</p>
            <p v-if="props.plan.customer_phone">
                {{ $t("installments.customer_phone") }}: {{ props.plan.customer_phone }}
            </p>
            <p>{{ $t("installments.invoice") }}: {{ props.plan.document_number }}</p>
            <p v-if="props.plan.posted_at">
                {{ $t("installments.invoice_date") }}:
                {{ $datetime(dateOnly(props.plan.posted_at)) }}
            </p>
            <p>
                {{ $t("installments.status") }}:
                {{ $t(`installments.status_${props.plan.status}`) }}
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
                {{ money(props.remainingAmount, props.plan.currency) }}
            </p>
            <p>
                {{ $t("installments.installment_count") }}: {{ props.plan.installment_count }} ·
                {{ $t("installments.interval") }}:
                {{ $t(`installments.interval_${props.plan.interval}`) }} ·
                {{ $t("installments.start_date") }}: {{ $date(dateOnly(props.plan.start_date)) }}
            </p>
            <p>
                {{ $t("installments.late_fee_policy") }}: {{ props.plan.late_fee_percent }}% —
                {{ props.plan.late_fee_grace_days }}
                {{ $t("installments.late_fee_grace_days") }}
            </p>
        </div>

        <div v-if="props.plan.guarantor_name" class="flex flex-col gap-1 text-sm">
            <p class="font-semibold">{{ $t("installments.guarantor") }}</p>
            <p>{{ $t("installments.guarantor_name") }}: {{ props.plan.guarantor_name }}</p>
            <p v-if="props.plan.guarantor_phone">
                {{ $t("installments.guarantor_phone") }}: {{ props.plan.guarantor_phone }}
            </p>
            <p v-if="props.plan.guarantor_national_id">
                {{ $t("installments.guarantor_national_id") }}:
                {{ props.plan.guarantor_national_id }}
            </p>
        </div>

        <table class="w-full text-sm">
            <thead>
                <tr class="text-start text-slate-500">
                    <th class="py-1 text-start">#</th>
                    <th class="py-1 text-start">{{ $t("installments.due_date") }}</th>
                    <th class="py-1 text-start">{{ $t("installments.amount") }}</th>
                    <th class="py-1 text-start">{{ $t("installments.status") }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in props.rows" :key="row.number" class="border-t">
                    <td class="py-2">{{ row.number }}</td>
                    <td class="py-2">{{ $date(dateOnly(row.due_date)) }}</td>
                    <td class="py-2">{{ money(row.amount, props.plan.currency) }}</td>
                    <td class="py-2">{{ $t(`installments.row_status_${row.status}`) }}</td>
                </tr>
            </tbody>
        </table>

        <p v-if="props.plan.notes" class="text-sm">
            {{ $t("installments.notes") }}: {{ props.plan.notes }}
        </p>

        <div class="grid grid-cols-3 gap-8 pt-10 text-sm">
            <div>
                <p>{{ $t("installments.signature_customer") }}</p>
                <p class="mt-10 border-t border-slate-400 pt-1">{{ props.plan.customer_name }}</p>
            </div>
            <div>
                <p>{{ $t("installments.signature_guarantor") }}</p>
                <p class="mt-10 border-t border-slate-400 pt-1">
                    {{ props.plan.guarantor_name ?? "—" }}
                </p>
            </div>
            <div>
                <p>{{ $t("installments.signature_shop") }}</p>
                <p class="mt-10 border-t border-slate-400 pt-1">{{ props.business.name }}</p>
            </div>
        </div>
    </div>
</template>
