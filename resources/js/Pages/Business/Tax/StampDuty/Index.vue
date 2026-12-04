<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import { computed } from "vue";

interface Assessment {
    id: number;
    document_type: string;
    document_id: number | null;
    reference: string | null;
    rule_id: number | null;
    base_amount: string;
    duty_amount: string;
    status: string;
    period_start: string;
    remitted_at: string | null;
    created_at: string;
}

interface Remittance {
    id: number;
    period_start: string;
    total_amount: string;
    remitted_at: string;
}

interface CashAccount {
    id: number;
    name: string;
    type: string;
    currency: string;
}

interface ManualRule {
    id: number;
    document_type: string;
    calculation: string;
    amount: string | null;
    rate: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    summary: { payable: string; pending: string };
    assessments: Assessment[];
    remittances: Remittance[];
    cashAccounts: CashAccount[];
    currentMonth: string;
    documentTypes: string[];
    manualRules: ManualRule[];
}>();

const remitForm = useForm({
    period_start: props.currentMonth,
    cash_account_id: props.cashAccounts[0]?.id ?? null,
});

const manualForm = useForm({
    rule_id: props.manualRules[0]?.id ?? null,
    document_type: props.manualRules[0]?.document_type ?? "receipt",
    base_amount: "",
    reference: "",
});

const selectedManualRule = computed(() =>
    props.manualRules.find((rule) => rule.id === Number(manualForm.rule_id)),
);
</script>

<template>
    <div class="space-y-6 p-6">
        <div class="flex items-start justify-between">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("stamp_duty.title") }}</h1>
                <p class="text-sm text-slate-500">{{ $t("stamp_duty.subtitle") }}</p>
            </div>
            <Link
                :href="`/businesses/${props.business.id}/stamp-duty-rules`"
                class="rounded border px-3 py-2 text-sm"
            >
                {{ $t("stamp_duty.rules") }}
            </Link>
        </div>

        <div class="rounded border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
            {{ $t("stamp_duty.law_note") }}
            <br />
            {{ $t("stamp_duty.advertising_note") }}
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div class="rounded border p-4">
                <div class="text-sm text-slate-500">{{ $t("stamp_duty.payable_balance") }}</div>
                <div class="text-xl font-bold">{{ props.summary.payable }}</div>
            </div>
            <div class="rounded border p-4">
                <div class="text-sm text-slate-500">{{ $t("stamp_duty.pending") }}</div>
                <div class="text-xl font-bold">{{ props.summary.pending }}</div>
            </div>
        </div>

        <div class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("stamp_duty.remit") }}</h2>
            <p class="mb-3 text-sm text-slate-500">{{ $t("stamp_duty.remit_hint") }}</p>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="
                    remitForm.post(`/businesses/${props.business.id}/stamp-duty-assessments/remit`)
                "
            >
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("stamp_duty.period_start") }}</span>
                    <input
                        v-model="remitForm.period_start"
                        type="date"
                        class="rounded border px-2 py-1"
                    />
                </label>
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("stamp_duty.cash_account") }}</span>
                    <select v-model="remitForm.cash_account_id" class="rounded border px-2 py-1">
                        <option
                            v-for="account in props.cashAccounts"
                            :key="account.id"
                            :value="account.id"
                        >
                            {{ account.name }}
                        </option>
                    </select>
                </label>
                <button
                    type="submit"
                    :disabled="remitForm.processing"
                    class="rounded bg-slate-900 px-3 py-2 text-sm text-white disabled:opacity-50"
                >
                    {{ $t("stamp_duty.remit") }}
                </button>
            </form>
            <p v-if="remitForm.errors.period_start" class="mt-2 text-sm text-red-700">
                {{ remitForm.errors.period_start }}
            </p>
        </div>

        <div class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("stamp_duty.manual_assessment") }}</h2>
            <p class="mb-3 text-sm text-slate-500">{{ $t("stamp_duty.manual_hint") }}</p>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="
                    manualForm.post(`/businesses/${props.business.id}/stamp-duty-assessments`)
                "
            >
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("stamp_duty.rules") }}</span>
                    <select
                        v-model="manualForm.rule_id"
                        class="rounded border px-2 py-1"
                        @change="
                            manualForm.document_type =
                                selectedManualRule?.document_type ?? manualForm.document_type
                        "
                    >
                        <option v-for="rule in props.manualRules" :key="rule.id" :value="rule.id">
                            {{ $t(`stamp_duty.document_${rule.document_type}`) }} —
                            {{ rule.calculation === "fixed" ? rule.amount : `${rule.rate}%` }}
                        </option>
                    </select>
                </label>
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("stamp_duty.base_amount") }}</span>
                    <input
                        v-model="manualForm.base_amount"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="rounded border px-2 py-1"
                    />
                </label>
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("stamp_duty.reference") }}</span>
                    <input
                        v-model="manualForm.reference"
                        type="text"
                        class="rounded border px-2 py-1"
                    />
                </label>
                <button
                    type="submit"
                    :disabled="manualForm.processing || props.manualRules.length === 0"
                    class="rounded bg-slate-900 px-3 py-2 text-sm text-white disabled:opacity-50"
                >
                    {{ $t("stamp_duty.manual_assessment") }}
                </button>
            </form>
            <p v-if="manualForm.errors.base_amount" class="mt-2 text-sm text-red-700">
                {{ manualForm.errors.base_amount }}
            </p>
        </div>

        <div class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("stamp_duty.assessments") }}</h2>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-start text-slate-500">
                        <th class="py-1 text-start">{{ $t("stamp_duty.document_type") }}</th>
                        <th class="py-1 text-start">{{ $t("stamp_duty.base_amount") }}</th>
                        <th class="py-1 text-start">{{ $t("stamp_duty.duty_amount") }}</th>
                        <th class="py-1 text-start">{{ $t("stamp_duty.status") }}</th>
                        <th class="py-1 text-start">{{ $t("stamp_duty.period_start") }}</th>
                        <th class="py-1 text-start"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="assessment in props.assessments"
                        :key="assessment.id"
                        class="border-t"
                    >
                        <td class="py-1">
                            {{ $t(`stamp_duty.document_${assessment.document_type}`) }}
                        </td>
                        <td class="py-1">{{ assessment.base_amount }}</td>
                        <td class="py-1">{{ assessment.duty_amount }}</td>
                        <td class="py-1">{{ $t(`stamp_duty.status_${assessment.status}`) }}</td>
                        <td class="py-1">{{ assessment.period_start }}</td>
                        <td class="py-1">
                            <Link
                                :href="`/businesses/${props.business.id}/stamp-duty-assessments/${assessment.id}`"
                                class="text-sm underline"
                            >
                                →
                            </Link>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("stamp_duty.remittances") }}</h2>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-start text-slate-500">
                        <th class="py-1 text-start">{{ $t("stamp_duty.period_start") }}</th>
                        <th class="py-1 text-start">{{ $t("stamp_duty.duty_amount") }}</th>
                        <th class="py-1 text-start">{{ $t("stamp_duty.remitted_at") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="remittance in props.remittances"
                        :key="remittance.id"
                        class="border-t"
                    >
                        <td class="py-1">{{ remittance.period_start }}</td>
                        <td class="py-1">{{ remittance.total_amount }}</td>
                        <td class="py-1">{{ remittance.remitted_at }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
