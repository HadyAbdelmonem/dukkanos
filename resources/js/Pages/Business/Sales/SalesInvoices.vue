<script setup lang="ts">
import { ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import Pagination from "../../../Components/Pagination.vue";
import SalesPageHeader from "../../../Components/Sales/SalesPageHeader.vue";
import SalesFilterBar from "../../../Components/Sales/SalesFilterBar.vue";
import SalesStatusBadge from "../../../Components/Sales/SalesStatusBadge.vue";
import SalesEntitySearch from "../../../Components/Sales/SalesEntitySearch.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import { dateTime, money } from "../../../Components/Sales/salesFormat";

// Sales invoices index (F8.3): filters
// (document number, salesperson, branch,
// date range, outstanding) with the
// salesperson, notes, outstanding and
// date columns. The filters are a plain
// GET form; the server re-applies them
// inside the business scope.
const props = defineProps<{
    business: { id: number; name: string };
    invoices: {
        data: {
            id: number;
            document_number: string;
            status: string;
            total_amount: string;
            outstanding_amount: string;
            due_date: string | null;
            // F8.11: the invoice profit — the
            // key exists only for permitted
            // viewers (null for drafts and
            // cancelled invoices).
            profit?: {
                net_revenue: string;
                cost: string;
                profit: string;
                margin_percent: string | null;
            } | null;
            notes: string | null;
            customer: { id: number; name: string; code: string } | null;
            salesperson: { id: number; name: string } | null;
            branch: { id: number; name_ar: string } | null;
            created_at: string;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: {
        q: string | null;
        customer_id: string | null;
        status: string | null;
        salesperson_id: string | null;
        branch_id: string | null;
        date_from: string | null;
        date_to: string | null;
        outstanding: string | null;
    };
    branches: { id: number; name_ar: string }[];
    customers?: { id: number; name: string; code: string; phone: string | null }[];
    salespeople: { id: number; name: string }[];
    canManage: boolean;
    canViewProfit: boolean;
}>();

const customerFilterId = ref<number | null>(
    props.filters.customer_id ? Number(props.filters.customer_id) : null,
);
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-6xl flex-col gap-6">
            <SalesPageHeader :title="$t('sales.invoices')">
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/sales/invoices/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("sales.create") }}
                </a>
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/sales/pos`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.pos") }}
                </a>
            </SalesPageHeader>

            <SalesFilterBar :clear-href="`/businesses/${props.business.id}/sales/invoices`">
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.document_number") }}
                    <input
                        type="text"
                        name="q"
                        :value="props.filters.q ?? ''"
                        :placeholder="$t('sales.search_document')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.customer") }}
                    <SalesEntitySearch
                        v-model="customerFilterId"
                        name="customer_id"
                        allow-clear
                        :placeholder="$t('sales.customer_search_placeholder')"
                        :options="
                            (props.customers ?? []).map((customer) => ({
                                id: customer.id,
                                label: customer.name,
                                sublabel: customer.phone ?? customer.code,
                            }))
                        "
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.salesperson") }}
                    <select
                        name="salesperson_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("sales.all") }}</option>
                        <option
                            v-for="person in props.salespeople"
                            :key="person.id"
                            :value="person.id"
                            :selected="String(person.id) === props.filters.salesperson_id"
                        >
                            {{ person.name }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.branch") }}
                    <select
                        name="branch_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("sales.all") }}</option>
                        <option
                            v-for="branch in props.branches"
                            :key="branch.id"
                            :value="branch.id"
                            :selected="String(branch.id) === props.filters.branch_id"
                        >
                            {{ branch.name_ar }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.status") }}
                    <select
                        name="status"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("sales.all") }}</option>
                        <option value="draft" :selected="props.filters.status === 'draft'">
                            {{ $t("sales.draft") }}
                        </option>
                        <option value="posted" :selected="props.filters.status === 'posted'">
                            {{ $t("sales.posted") }}
                        </option>
                        <option value="cancelled" :selected="props.filters.status === 'cancelled'">
                            {{ $t("sales.cancelled") }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.from") }}
                    <input
                        type="date"
                        name="date_from"
                        :value="props.filters.date_from ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.to") }}
                    <input
                        type="date"
                        name="date_to"
                        :value="props.filters.date_to ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        name="outstanding"
                        value="yes"
                        :checked="props.filters.outstanding === 'yes'"
                    />
                    {{ $t("sales.outstanding_only") }}
                </label>
            </SalesFilterBar>

            <EmptyState
                v-if="props.invoices.data.length === 0"
                :title="$t('sales_pages.empty_title')"
                :message="$t('sales_pages.empty_message')"
            />

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.document_number") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.customer") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.salesperson") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.branch") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.total") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.outstanding") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.due_date") }}
                            </th>
                            <th
                                v-if="props.canViewProfit"
                                class="px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ $t("sales.profit") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.notes") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.created_at") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="invoice in props.invoices.data"
                            :key="invoice.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${props.business.id}/sales/invoices/${invoice.id}`"
                                    class="text-cyan-700 underline"
                                >
                                    {{ invoice.document_number }}
                                </a>
                                <a
                                    v-if="props.canManage && invoice.status === 'draft'"
                                    :href="`/businesses/${props.business.id}/sales/invoices/${invoice.id}/edit`"
                                    class="ms-2 text-sm text-cyan-700 underline"
                                >
                                    {{ $t("sales.edit") }}
                                </a>
                            </td>
                            <td class="px-4 py-2">{{ invoice.customer?.name }}</td>
                            <td class="px-4 py-2">{{ invoice.salesperson?.name ?? "—" }}</td>
                            <td class="px-4 py-2">{{ invoice.branch?.name_ar ?? "—" }}</td>
                            <td class="px-4 py-2">
                                <SalesStatusBadge
                                    :status="invoice.status"
                                    :label="$t(`sales.${invoice.status}`)"
                                />
                            </td>
                            <td class="px-4 py-2">{{ money(invoice.total_amount) }}</td>
                            <td class="px-4 py-2">
                                {{
                                    invoice.status === "posted"
                                        ? money(invoice.outstanding_amount)
                                        : "—"
                                }}
                            </td>
                            <td class="px-4 py-2">{{ $date(invoice.due_date ?? "—") }}</td>
                            <td v-if="props.canViewProfit" class="px-4 py-2">
                                {{ invoice.profit ? money(invoice.profit.profit) : "—" }}
                            </td>
                            <td class="max-w-40 truncate px-4 py-2" :title="invoice.notes ?? ''">
                                {{ invoice.notes ?? "—" }}
                            </td>
                            <td class="px-4 py-2">{{ $datetime(dateTime(invoice.created_at)) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :links="props.invoices.links" />
        </div>
    </AppLayout>
</template>
