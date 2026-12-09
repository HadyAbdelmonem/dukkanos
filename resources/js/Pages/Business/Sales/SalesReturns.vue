<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import SalesPageHeader from "../../../Components/Sales/SalesPageHeader.vue";
import SalesFilterBar from "../../../Components/Sales/SalesFilterBar.vue";
import SalesStatusBadge from "../../../Components/Sales/SalesStatusBadge.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import { dateTime, money } from "../../../Components/Sales/salesFormat";

// Sales returns index (F8.9): filters
// (document number, customer, status,
// type, disposition, date range) with
// the linked invoice and the settlement
// columns. The filters are a plain GET
// form; the server re-applies them
// inside the business scope.
const props = defineProps<{
    business: { id: number; name: string };
    returns: {
        data: {
            id: number;
            document_number: string;
            status: string;
            return_type: string;
            disposition: string;
            settlement: string;
            total_amount: string;
            reason: string | null;
            customer: { id: number; name: string; code: string } | null;
            invoice: { id: number; document_number: string } | null;
            created_at: string;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    customers: { id: number; name: string; code: string }[];
    filters: {
        q: string | null;
        customer_id: string | null;
        status: string | null;
        return_type: string | null;
        disposition: string | null;
        date_from: string | null;
        date_to: string | null;
    };
    statuses: string[];
    returnTypes: string[];
    dispositions: string[];
    canManage: boolean;
    canCreateUnlinked: boolean;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-6xl flex-col gap-6">
            <SalesPageHeader :title="$t('sales.returns')">
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/sales/returns/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("sales_pages.create_return") }}
                </a>
                <a
                    :href="`/businesses/${props.business.id}/sales/invoices`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.invoices") }}
                </a>
            </SalesPageHeader>

            <SalesFilterBar :clear-href="`/businesses/${props.business.id}/sales/returns`">
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales_pages.return_number") }}
                    <input
                        type="text"
                        name="q"
                        :value="props.filters.q ?? ''"
                        :placeholder="$t('sales_pages.search_return')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.customer") }}
                    <select
                        name="customer_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("sales_pages.all_customers") }}</option>
                        <option
                            v-for="customer in props.customers"
                            :key="customer.id"
                            :value="customer.id"
                            :selected="String(customer.id) === props.filters.customer_id"
                        >
                            {{ customer.name }}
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
                        <option
                            v-for="status in props.statuses"
                            :key="status"
                            :value="status"
                            :selected="props.filters.status === status"
                        >
                            {{ $t(`sales.${status}`) }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.return_type") }}
                    <select
                        name="return_type"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("sales.all") }}</option>
                        <option
                            v-for="type in props.returnTypes"
                            :key="type"
                            :value="type"
                            :selected="props.filters.return_type === type"
                        >
                            {{ $t(`sales.return_${type}`) }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.disposition") }}
                    <select
                        name="disposition"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("sales.all") }}</option>
                        <option
                            v-for="disposition in props.dispositions"
                            :key="disposition"
                            :value="disposition"
                            :selected="props.filters.disposition === disposition"
                        >
                            {{ $t(`sales.disposition_${disposition}`) }}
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
            </SalesFilterBar>

            <EmptyState
                v-if="props.returns.data.length === 0"
                :title="$t('sales_pages.empty_title')"
                :message="$t('sales_pages.empty_message')"
            />

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales_pages.return_number") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.customer") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.linked_invoice") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.return_type") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.disposition") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.settlement") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.total") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.created_at") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="salesReturn in props.returns.data"
                            :key="salesReturn.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${props.business.id}/sales/returns/${salesReturn.id}`"
                                    class="text-cyan-700 underline"
                                >
                                    {{ salesReturn.document_number }}
                                </a>
                                <a
                                    v-if="props.canManage && salesReturn.status === 'draft'"
                                    :href="`/businesses/${props.business.id}/sales/returns/${salesReturn.id}/edit`"
                                    class="ms-2 text-sm text-cyan-700 underline"
                                >
                                    {{ $t("sales.edit") }}
                                </a>
                            </td>
                            <td class="px-4 py-2">{{ salesReturn.customer?.name }}</td>
                            <td class="px-4 py-2">
                                <a
                                    v-if="salesReturn.invoice !== null"
                                    :href="`/businesses/${props.business.id}/sales/invoices/${salesReturn.invoice.id}`"
                                    class="text-cyan-700 underline"
                                >
                                    {{ salesReturn.invoice.document_number }}
                                </a>
                                <span v-else>—</span>
                            </td>
                            <td class="px-4 py-2">
                                {{ $t(`sales.return_${salesReturn.return_type}`) }}
                            </td>
                            <td class="px-4 py-2">
                                {{ $t(`sales.disposition_${salesReturn.disposition}`) }}
                            </td>
                            <td class="px-4 py-2">
                                <SalesStatusBadge
                                    :status="salesReturn.status"
                                    :label="$t(`sales.${salesReturn.status}`)"
                                />
                            </td>
                            <td class="px-4 py-2">
                                {{
                                    salesReturn.status === "draft"
                                        ? "—"
                                        : $t(`sales.settlement_${salesReturn.settlement}`)
                                }}
                            </td>
                            <td class="px-4 py-2">{{ money(salesReturn.total_amount) }}</td>
                            <td class="px-4 py-2">{{ dateTime(salesReturn.created_at) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap gap-2">
                <a
                    v-for="link in props.returns.links"
                    :key="link.label"
                    :href="link.url ?? '#'"
                    :class="link.active ? 'font-bold' : 'text-cyan-700 underline'"
                >
                    {{ link.label.replaceAll("&laquo;", "«").replaceAll("&raquo;", "»") }}
                </a>
            </div>
        </div>
    </AppLayout>
</template>
