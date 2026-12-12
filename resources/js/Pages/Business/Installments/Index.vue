<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3";
import { ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import Pagination from "../../../Components/Pagination.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import { money, dateOnly } from "../../../Components/Sales/salesFormat";

interface InstallmentPlan {
    id: number;
    customer_name: string;
    document_number: string;
    currency: string;
    total_amount: string;
    down_payment_amount: string;
    remaining_amount: string;
    next_installment: { number: number; due_date: string; amount: string } | null;
    installment_count: number;
    status: string;
    created_at: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    plans: {
        data: InstallmentPlan[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: { q: string; status: string; overdue: boolean };
    canCreate: boolean;
}>();

const q = ref(props.filters.q);
const status = ref(props.filters.status);
const overdue = ref(props.filters.overdue);

function applyFilters(): void {
    router.get(
        `/businesses/${props.business.id}/installments`,
        {
            q: q.value || undefined,
            status: status.value || undefined,
            overdue: overdue.value ? 1 : undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function statusTone(planStatus: string): string {
    if (planStatus === "active") return "bg-emerald-100 text-emerald-800";
    if (planStatus === "completed") return "bg-cyan-100 text-cyan-800";
    if (planStatus === "cancelled") return "bg-red-100 text-red-800";
    return "bg-slate-100 text-slate-700";
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("installments.title") }}</h1>
                <Link
                    v-if="props.canCreate"
                    :href="`/businesses/${props.business.id}/installments/create`"
                    class="rounded bg-slate-900 px-3 py-2 text-sm text-white"
                >
                    {{ $t("installments.create") }}
                </Link>
            </div>

            <form
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                @submit.prevent="applyFilters"
            >
                <label class="flex flex-col gap-1">
                    {{ $t("installments.search_placeholder") }}
                    <input
                        v-model="q"
                        type="search"
                        class="w-64 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.filter_status") }}
                    <select
                        v-model="status"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("installments.filter_all_statuses") }}</option>
                        <option value="active">{{ $t("installments.status_active") }}</option>
                        <option value="completed">
                            {{ $t("installments.status_completed") }}
                        </option>
                        <option value="cancelled">
                            {{ $t("installments.status_cancelled") }}
                        </option>
                    </select>
                </label>
                <label class="flex items-center gap-2 pb-2">
                    <input v-model="overdue" type="checkbox" />
                    {{ $t("installments.filter_overdue_only") }}
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                >
                    {{ $t("app.filter") }}
                </button>
            </form>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <EmptyState
                    v-if="props.plans.data.length === 0"
                    :title="$t('installments.empty')"
                />
                <table v-else class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.customer") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.invoice") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.plan_total") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.remaining") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.next_installment") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.installment_count") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.status") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="plan in props.plans.data"
                            :key="plan.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                <Link
                                    :href="`/businesses/${props.business.id}/installments/${plan.id}`"
                                    class="font-semibold text-sky-700"
                                >
                                    {{ plan.customer_name }}
                                </Link>
                            </td>
                            <td class="px-4 py-2">{{ plan.document_number }}</td>
                            <td class="px-4 py-2">{{ money(plan.total_amount, plan.currency) }}</td>
                            <td class="px-4 py-2">
                                {{ money(plan.remaining_amount, plan.currency) }}
                            </td>
                            <td class="px-4 py-2">
                                <span v-if="plan.next_installment">
                                    {{ money(plan.next_installment.amount, plan.currency) }} ·
                                    {{ $date(dateOnly(plan.next_installment.due_date)) }}
                                </span>
                                <span v-else>—</span>
                            </td>
                            <td class="px-4 py-2">{{ plan.installment_count }}</td>
                            <td class="px-4 py-2">
                                <span
                                    :class="`rounded-full px-2 py-0.5 text-xs font-medium ${statusTone(plan.status)}`"
                                >
                                    {{ $t(`installments.status_${plan.status}`) }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="mt-4">
                    <Pagination :links="props.plans.links" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
