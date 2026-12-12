<script setup lang="ts">
import { Link, router, useForm, usePage } from "@inertiajs/vue3";
import { computed, reactive } from "vue";
import { trans } from "laravel-vue-i18n";
import Pagination from "../../../../Components/Pagination.vue";
import PrintButton from "../../../../Components/PrintButton.vue";
import AppLayout from "../../../../Layouts/AppLayout.vue";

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
    deductions: {
        data: Deduction[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    remittances: {
        data: Remittance[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    filters: {
        search: string | null;
        direction: string | null;
        status: string | null;
        period_start: string | null;
    };
    directions: string[];
    statuses: string[];
    cashAccounts: CashAccount[];
    currentQuarter: string;
    categories: string[];
}>();

const filters = reactive({
    search: props.filters.search ?? "",
    direction: props.filters.direction ?? "",
    status: props.filters.status ?? "",
    period_start: props.filters.period_start ?? "",
});

function applyFilters(): void {
    router.get(`/businesses/${props.business.id}/withholding-deductions`, filters, {
        preserveState: true,
        replace: true,
    });
}

function statusBadgeClass(status: string): string {
    if (status === "remitted" || status === "claimed") {
        return "bg-emerald-100 text-emerald-800";
    }
    if (status === "reversed") {
        return "bg-red-100 text-red-800";
    }
    return "bg-amber-100 text-amber-800";
}

const remitForm = useForm({
    period_start: props.currentQuarter,
    cash_account_id: props.cashAccounts[0]?.id ?? null,
});

function remit(): void {
    if (!confirm(trans("withholding.remit_confirm"))) {
        return;
    }
    remitForm.post(`/businesses/${props.business.id}/withholding-deductions/remit`);
}
const page = usePage<{ permissions?: string[] }>();
const canManage = computed(
    () => page.props.permissions === undefined || page.props.permissions.includes("tax.manage"),
);
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-start justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <div>
                    <h1 class="text-2xl font-bold">{{ $t("withholding.title") }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ $t("withholding.subtitle") }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <PrintButton />
                    <Link
                        :href="`/businesses/${props.business.id}/withholding-rules`"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("withholding.rules") }}
                    </Link>
                </div>
            </div>

            <div
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                {{ $t("withholding.non_resident_note") }}
            </div>

            <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">
                        {{ $t("withholding.receivable_balance") }}
                    </div>
                    <div class="font-semibold">{{ props.summary.receivable }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">
                        {{ $t("withholding.payable_balance") }}
                    </div>
                    <div class="font-semibold">{{ props.summary.payable }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">
                        {{ $t("withholding.pending_receivable") }}
                    </div>
                    <div class="font-semibold">{{ props.summary.pending_receivable }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">
                        {{ $t("withholding.pending_payable") }}
                    </div>
                    <div class="font-semibold">{{ props.summary.pending_payable }}</div>
                </div>
            </div>

            <div v-if="canManage" class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("withholding.remit") }}</h2>
                <p class="mb-3 text-sm text-slate-500">{{ $t("withholding.remit_hint") }}</p>
                <form class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2" @submit.prevent="remit">
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("withholding.period_start") }}
                        <input
                            v-model="remitForm.period_start"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("withholding.cash_account") }}
                        <select
                            v-model="remitForm.cash_account_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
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
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("withholding.remit") }}
                    </button>
                </form>
                <p v-if="remitForm.errors.period_start" class="mt-1 text-sm text-red-600">
                    {{ remitForm.errors.period_start }}
                </p>
                <p v-if="remitForm.errors.cash_account_id" class="mt-1 text-sm text-red-600">
                    {{ remitForm.errors.cash_account_id }}
                </p>
            </div>

            <form
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4 print:hidden"
                @submit.prevent="applyFilters"
            >
                <label class="flex min-w-52 flex-1 flex-col gap-1 text-sm">
                    {{ $t("app.actions.search") }}
                    <input
                        v-model="filters.search"
                        type="search"
                        :placeholder="$t('withholding.search_placeholder')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("withholding.direction") }}
                    <select
                        v-model="filters.direction"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("withholding.all") }}</option>
                        <option
                            v-for="direction in props.directions"
                            :key="direction"
                            :value="direction"
                        >
                            {{ $t(`withholding.direction_${direction}`) }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("withholding.status") }}
                    <select
                        v-model="filters.status"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("withholding.all") }}</option>
                        <option v-for="status in props.statuses" :key="status" :value="status">
                            {{ $t(`withholding.status_${status}`) }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("withholding.period_start") }}
                    <input
                        v-model="filters.period_start"
                        type="date"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("withholding.filters") }}
                </button>
                <a
                    :href="`/businesses/${props.business.id}/withholding-deductions`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("withholding.clear_filters") }}
                </a>
            </form>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("withholding.deductions") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.payment") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.party") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.direction") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.category") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.base_amount") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.rate") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.withheld_amount") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.certificate") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.period") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.status") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="deduction in props.deductions.data"
                                :key="deduction.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    <Link
                                        :href="`/businesses/${props.business.id}/withholding-deductions/${deduction.id}`"
                                        class="font-medium text-cyan-700 underline"
                                    >
                                        {{ deduction.payment_document_number ?? deduction.id }}
                                    </Link>
                                </td>
                                <td class="px-4 py-2">{{ deduction.party_name ?? "—" }}</td>
                                <td class="px-4 py-2">
                                    {{ $t(`withholding.direction_${deduction.direction}`) }}
                                </td>
                                <td class="px-4 py-2">
                                    {{ $t(`withholding.category_${deduction.category}`) }}
                                </td>
                                <td class="px-4 py-2">{{ deduction.base_amount }}</td>
                                <td class="px-4 py-2">{{ deduction.rate }}%</td>
                                <td class="px-4 py-2">{{ deduction.withheld_amount }}</td>
                                <td class="px-4 py-2">
                                    {{ deduction.certificate_number ?? "—" }}
                                </td>
                                <td class="px-4 py-2">{{ deduction.period_start }}</td>
                                <td class="px-4 py-2">
                                    <span
                                        class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                                        :class="statusBadgeClass(deduction.status)"
                                    >
                                        {{ $t(`withholding.status_${deduction.status}`) }}
                                    </span>
                                </td>
                            </tr>
                            <tr v-if="props.deductions.data.length === 0">
                                <td class="px-4 py-2 text-slate-500" colspan="11">
                                    {{ $t("withholding.empty_deductions") }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Pagination :links="props.deductions.links" class="mt-3" />
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("withholding.remittances") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.period_start") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.withheld_amount") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.status_remitted") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="remittance in props.remittances.data"
                                :key="remittance.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">{{ remittance.period_start }}</td>
                                <td class="px-4 py-2">{{ remittance.total_amount }}</td>
                                <td class="px-4 py-2">{{ $datetime(remittance.remitted_at) }}</td>
                            </tr>
                            <tr v-if="props.remittances.data.length === 0">
                                <td class="px-4 py-2 text-slate-500" colspan="3">
                                    {{ $t("withholding.empty_remittances") }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Pagination :links="props.remittances.links" class="mt-3" />
            </div>
        </div>
    </AppLayout>
</template>
