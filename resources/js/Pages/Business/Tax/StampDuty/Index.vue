<script setup lang="ts">
import { Link, router, useForm, usePage } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import { computed, reactive } from "vue";
import FieldError from "../../../../Components/FieldError.vue";
import Pagination from "../../../../Components/Pagination.vue";
import PrintButton from "../../../../Components/PrintButton.vue";
import AppLayout from "../../../../Layouts/AppLayout.vue";

interface Assessment {
    id: number;
    document_type: string;
    document_id: number | null;
    document_url: string | null;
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
    assessments: {
        data: Assessment[];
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
        status: string | null;
        document_type: string | null;
        period_start: string | null;
    };
    statuses: string[];
    cashAccounts: CashAccount[];
    currentMonth: string;
    documentTypes: string[];
    manualRules: ManualRule[];
}>();

const filters = reactive({
    search: props.filters.search ?? "",
    status: props.filters.status ?? "",
    document_type: props.filters.document_type ?? "",
    period_start: props.filters.period_start ?? "",
});

function applyFilters(): void {
    router.get(`/businesses/${props.business.id}/stamp-duty-assessments`, filters, {
        preserveState: true,
        replace: true,
    });
}

function statusBadgeClass(status: string): string {
    if (status === "remitted") {
        return "bg-emerald-100 text-emerald-800";
    }
    if (status === "reversed") {
        return "bg-red-100 text-red-800";
    }
    return "bg-amber-100 text-amber-800";
}

const remitForm = useForm({
    period_start: props.currentMonth,
    cash_account_id: props.cashAccounts[0]?.id ?? null,
});

function remit(): void {
    if (!confirm(trans("stamp_duty.remit_confirm"))) {
        return;
    }
    remitForm.post(`/businesses/${props.business.id}/stamp-duty-assessments/remit`);
}

const manualForm = useForm({
    rule_id: props.manualRules[0]?.id ?? null,
    document_type: props.manualRules[0]?.document_type ?? "receipt",
    base_amount: "",
    reference: "",
});

const selectedManualRule = computed(() =>
    props.manualRules.find((rule) => rule.id === Number(manualForm.rule_id)),
);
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
                    <h1 class="text-2xl font-bold">{{ $t("stamp_duty.title") }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ $t("stamp_duty.subtitle") }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <PrintButton />
                    <Link
                        :href="`/businesses/${props.business.id}/stamp-duty-rules`"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("stamp_duty.rules") }}
                    </Link>
                </div>
            </div>

            <div
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                {{ $t("stamp_duty.law_note") }}
                <br />
                {{ $t("stamp_duty.advertising_note") }}
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">{{ $t("stamp_duty.payable_balance") }}</div>
                    <div class="text-xl font-bold">{{ props.summary.payable }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">{{ $t("stamp_duty.pending") }}</div>
                    <div class="text-xl font-bold">{{ props.summary.pending }}</div>
                </div>
            </div>

            <div v-if="canManage" class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("stamp_duty.remit") }}</h2>
                <p class="mb-3 text-sm text-slate-500">{{ $t("stamp_duty.remit_hint") }}</p>
                <form class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2" @submit.prevent="remit">
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stamp_duty.period_start") }}
                        <input
                            v-model="remitForm.period_start"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stamp_duty.cash_account") }}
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
                        {{ $t("stamp_duty.remit") }}
                    </button>
                </form>
                <FieldError :message="remitForm.errors.period_start" />
                <FieldError :message="remitForm.errors.cash_account_id" />
            </div>

            <div v-if="canManage" class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("stamp_duty.manual_assessment") }}</h2>
                <p class="mb-3 text-sm text-slate-500">{{ $t("stamp_duty.manual_hint") }}</p>
                <form
                    class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2"
                    @submit.prevent="
                        manualForm.post(`/businesses/${props.business.id}/stamp-duty-assessments`)
                    "
                >
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stamp_duty.rules") }}
                        <select
                            v-model="manualForm.rule_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            @change="
                                manualForm.document_type =
                                    selectedManualRule?.document_type ?? manualForm.document_type
                            "
                        >
                            <option
                                v-for="rule in props.manualRules"
                                :key="rule.id"
                                :value="rule.id"
                            >
                                {{ $t(`stamp_duty.document_${rule.document_type}`) }} —
                                {{ rule.calculation === "fixed" ? rule.amount : `${rule.rate}%` }}
                            </option>
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stamp_duty.base_amount") }}
                        <input
                            v-model="manualForm.base_amount"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stamp_duty.reference") }}
                        <input
                            v-model="manualForm.reference"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <button
                        type="submit"
                        :disabled="manualForm.processing || props.manualRules.length === 0"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("stamp_duty.manual_assessment") }}
                    </button>
                </form>
                <FieldError :message="manualForm.errors.rule_id" />
                <FieldError :message="manualForm.errors.document_type" />
                <FieldError :message="manualForm.errors.base_amount" />
                <FieldError :message="manualForm.errors.reference" />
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
                        :placeholder="$t('stamp_duty.search_placeholder')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("stamp_duty.document_type") }}
                    <select
                        v-model="filters.document_type"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("stamp_duty.all") }}</option>
                        <option v-for="type in props.documentTypes" :key="type" :value="type">
                            {{ $t(`stamp_duty.document_${type}`) }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("stamp_duty.status") }}
                    <select
                        v-model="filters.status"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("stamp_duty.all") }}</option>
                        <option v-for="status in props.statuses" :key="status" :value="status">
                            {{ $t(`stamp_duty.status_${status}`) }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("stamp_duty.period_start") }}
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
                    {{ $t("stamp_duty.filters") }}
                </button>
                <a
                    :href="`/businesses/${props.business.id}/stamp-duty-assessments`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("stamp_duty.clear_filters") }}
                </a>
            </form>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("stamp_duty.assessments") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stamp_duty.document_type") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stamp_duty.base_amount") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stamp_duty.duty_amount") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stamp_duty.status") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stamp_duty.period_start") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="assessment in props.assessments.data"
                                :key="assessment.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    {{ $t(`stamp_duty.document_${assessment.document_type}`) }}
                                </td>
                                <td class="px-4 py-2">{{ assessment.base_amount }}</td>
                                <td class="px-4 py-2">{{ assessment.duty_amount }}</td>
                                <td class="px-4 py-2">
                                    <span
                                        class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                                        :class="statusBadgeClass(assessment.status)"
                                    >
                                        {{ $t(`stamp_duty.status_${assessment.status}`) }}
                                    </span>
                                </td>
                                <td class="px-4 py-2">{{ assessment.period_start }}</td>
                                <td class="px-4 py-2">
                                    <Link
                                        :href="`/businesses/${props.business.id}/stamp-duty-assessments/${assessment.id}`"
                                        class="text-sm font-medium text-cyan-700 hover:underline"
                                    >
                                        {{ $t("stamp_duty.details") }}
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="props.assessments.data.length === 0">
                                <td class="px-4 py-2 text-slate-500" colspan="6">
                                    {{ $t("stamp_duty.empty_assessments") }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Pagination :links="props.assessments.links" class="mt-3" />
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("stamp_duty.remittances") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stamp_duty.period_start") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stamp_duty.duty_amount") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stamp_duty.remitted_at") }}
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
                                    {{ $t("stamp_duty.empty_remittances") }}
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
