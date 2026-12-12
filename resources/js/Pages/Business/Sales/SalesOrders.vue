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

// Sales orders index (F8.8): filters
// (document number, salesperson, branch,
// date range, status, awaiting arrival)
// with the awaiting-arrival count,
// salesperson, notes and date columns.
// The filters are a plain GET form; the
// server re-applies them inside the
// business scope.
const props = defineProps<{
    business: { id: number; name: string };
    orders: {
        data: {
            id: number;
            document_number: string;
            status: string;
            total_amount: string;
            notes: string | null;
            awaiting_lines_count: number;
            delivery_date: string | null;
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
        awaiting: string | null;
    };
    customers: { id: number; name: string; code: string; phone?: string | null }[];
    branches: { id: number; name_ar: string }[];
    salespeople: { id: number; name: string }[];
    canManage: boolean;
}>();

const customerFilterId = ref<number | null>(
    props.filters.customer_id ? Number(props.filters.customer_id) : null,
);
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-6xl flex-col gap-6">
            <SalesPageHeader :title="$t('sales.orders')">
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/sales/orders/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("sales_pages.create_order") }}
                </a>
                <a
                    :href="`/businesses/${props.business.id}/sales/quotations`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.quotations") }}
                </a>
                <a
                    :href="`/businesses/${props.business.id}/sales/invoices`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.invoices") }}
                </a>
            </SalesPageHeader>

            <SalesFilterBar :clear-href="`/businesses/${props.business.id}/sales/orders`">
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales_pages.order_number") }}
                    <input
                        type="text"
                        name="q"
                        :value="props.filters.q ?? ''"
                        :placeholder="$t('sales_pages.search_order')"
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
                            props.customers.map((customer) => ({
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
                        <option value="confirmed" :selected="props.filters.status === 'confirmed'">
                            {{ $t("sales.confirmed") }}
                        </option>
                        <option
                            value="partially_fulfilled"
                            :selected="props.filters.status === 'partially_fulfilled'"
                        >
                            {{ $t("sales.partially_fulfilled") }}
                        </option>
                        <option value="fulfilled" :selected="props.filters.status === 'fulfilled'">
                            {{ $t("sales.fulfilled") }}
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
                <label class="flex items-center gap-1 text-sm">
                    <input
                        type="checkbox"
                        name="awaiting"
                        value="1"
                        :checked="props.filters.awaiting === '1'"
                    />
                    {{ $t("sales.awaiting_arrival_only") }}
                </label>
            </SalesFilterBar>

            <EmptyState
                v-if="props.orders.data.length === 0"
                :title="$t('sales_pages.empty_title')"
                :message="$t('sales_pages.empty_message')"
            />

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales_pages.order_number") }}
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
                                {{ $t("sales.awaiting_arrival") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.total") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.notes") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.delivery_date") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.created_at") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="order in props.orders.data"
                            :key="order.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${props.business.id}/sales/orders/${order.id}`"
                                    class="text-cyan-700 underline"
                                >
                                    {{ order.document_number }}
                                </a>
                                <a
                                    v-if="props.canManage && order.status === 'draft'"
                                    :href="`/businesses/${props.business.id}/sales/orders/${order.id}/edit`"
                                    class="ms-2 text-sm text-cyan-700 underline"
                                >
                                    {{ $t("sales.edit") }}
                                </a>
                            </td>
                            <td class="px-4 py-2">{{ order.customer?.name }}</td>
                            <td class="px-4 py-2">{{ order.salesperson?.name ?? "—" }}</td>
                            <td class="px-4 py-2">{{ order.branch?.name_ar ?? "—" }}</td>
                            <td class="px-4 py-2">
                                <SalesStatusBadge
                                    :status="order.status"
                                    :label="$t(`sales.${order.status}`)"
                                />
                            </td>
                            <td class="px-4 py-2">
                                {{
                                    order.awaiting_lines_count > 0
                                        ? order.awaiting_lines_count
                                        : "—"
                                }}
                            </td>
                            <td class="px-4 py-2">{{ money(order.total_amount) }}</td>
                            <td class="max-w-40 truncate px-4 py-2" :title="order.notes ?? ''">
                                {{ order.notes ?? "—" }}
                            </td>
                            <td class="px-4 py-2">{{ $date(order.delivery_date ?? "—") }}</td>
                            <td class="px-4 py-2">{{ $datetime(dateTime(order.created_at)) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :links="props.orders.links" />
        </div>
    </AppLayout>
</template>
