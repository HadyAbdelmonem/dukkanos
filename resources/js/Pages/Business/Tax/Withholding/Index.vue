<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";

interface Deduction {
    id: number;
    direction: string;
    party_type: string;
    party_name: string | null;
    payment_document_number: string | null;
    payment_type: string | null;
    category: string;
    rate: string;
    base_amount: string;
    withheld_amount: string;
    certificate_number: string | null;
    certificate_date: string | null;
    status: string;
    period_start: string;
    remitted_at: string | null;
    claimed_at: string | null;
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

const props = defineProps<{
    business: { id: number; name: string };
    summary: {
        receivable: string;
        payable: string;
        pending_receivable: string;
        pending_payable: string;
    };
    deductions: Deduction[];
    remittances: Remittance[];
    cashAccounts: CashAccount[];
    currentQuarter: string;
    categories: string[];
}>();

const remitForm = useForm({
    period_start: props.currentQuarter,
    cash_account_id: props.cashAccounts[0]?.id ?? null,
});
</script>

<template>
    <div class="space-y-6 p-6">
        <div class="flex items-start justify-between">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("withholding.title") }}</h1>
                <p class="text-sm text-slate-500">{{ $t("withholding.subtitle") }}</p>
            </div>
            <Link
                :href="`/businesses/${props.business.id}/withholding-rules`"
                class="rounded border px-3 py-2 text-sm"
            >
                {{ $t("withholding.rules") }}
            </Link>
        </div>

        <div class="rounded border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
            {{ $t("withholding.non_resident_note") }}
        </div>

        <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
            <div class="rounded border p-4">
                <div class="text-sm text-slate-500">{{ $t("withholding.receivable_balance") }}</div>
                <div class="font-semibold">{{ props.summary.receivable }}</div>
            </div>
            <div class="rounded border p-4">
                <div class="text-sm text-slate-500">{{ $t("withholding.payable_balance") }}</div>
                <div class="font-semibold">{{ props.summary.payable }}</div>
            </div>
            <div class="rounded border p-4">
                <div class="text-sm text-slate-500">{{ $t("withholding.pending_receivable") }}</div>
                <div class="font-semibold">{{ props.summary.pending_receivable }}</div>
            </div>
            <div class="rounded border p-4">
                <div class="text-sm text-slate-500">{{ $t("withholding.pending_payable") }}</div>
                <div class="font-semibold">{{ props.summary.pending_payable }}</div>
            </div>
        </div>

        <div class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("withholding.remit") }}</h2>
            <p class="mb-3 text-sm text-slate-500">{{ $t("withholding.remit_hint") }}</p>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="
                    remitForm.post(`/businesses/${props.business.id}/withholding-deductions/remit`)
                "
            >
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("withholding.period_start") }}</span>
                    <input
                        v-model="remitForm.period_start"
                        type="date"
                        class="rounded border px-2 py-1"
                    />
                </label>
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("withholding.cash_account") }}</span>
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
                    {{ $t("withholding.remit") }}
                </button>
            </form>
            <p v-if="remitForm.errors.period_start" class="mt-2 text-sm text-red-700">
                {{ remitForm.errors.period_start }}
            </p>
            <p v-if="remitForm.errors.cash_account_id" class="mt-2 text-sm text-red-700">
                {{ remitForm.errors.cash_account_id }}
            </p>
        </div>

        <div class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("withholding.deductions") }}</h2>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-start text-slate-500">
                        <th class="py-1 text-start">{{ $t("withholding.payment") }}</th>
                        <th class="py-1 text-start">{{ $t("withholding.party") }}</th>
                        <th class="py-1 text-start">{{ $t("withholding.direction") }}</th>
                        <th class="py-1 text-start">{{ $t("withholding.category") }}</th>
                        <th class="py-1 text-start">{{ $t("withholding.withheld_amount") }}</th>
                        <th class="py-1 text-start">{{ $t("withholding.status") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="deduction in props.deductions" :key="deduction.id" class="border-t">
                        <td class="py-1">
                            <Link
                                :href="`/businesses/${props.business.id}/withholding-deductions/${deduction.id}`"
                                class="text-sky-700 underline"
                            >
                                {{ deduction.payment_document_number ?? deduction.id }}
                            </Link>
                        </td>
                        <td class="py-1">{{ deduction.party_name ?? "—" }}</td>
                        <td class="py-1">
                            {{ $t(`withholding.direction_${deduction.direction}`) }}
                        </td>
                        <td class="py-1">{{ $t(`withholding.category_${deduction.category}`) }}</td>
                        <td class="py-1">{{ deduction.withheld_amount }}</td>
                        <td class="py-1">{{ $t(`withholding.status_${deduction.status}`) }}</td>
                    </tr>
                    <tr v-if="props.deductions.length === 0">
                        <td class="py-2 text-slate-500" colspan="6">—</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("withholding.remittances") }}</h2>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-start text-slate-500">
                        <th class="py-1 text-start">{{ $t("withholding.period_start") }}</th>
                        <th class="py-1 text-start">{{ $t("withholding.withheld_amount") }}</th>
                        <th class="py-1 text-start">{{ $t("withholding.status_remitted") }}</th>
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
                    <tr v-if="props.remittances.length === 0">
                        <td class="py-2 text-slate-500" colspan="3">—</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
