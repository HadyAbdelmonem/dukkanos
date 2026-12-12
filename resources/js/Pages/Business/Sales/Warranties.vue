<script setup lang="ts">
import { ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import Pagination from "../../../Components/Pagination.vue";
import SalesPageHeader from "../../../Components/Sales/SalesPageHeader.vue";
import SalesFilterBar from "../../../Components/Sales/SalesFilterBar.vue";
import SalesStatusBadge from "../../../Components/Sales/SalesStatusBadge.vue";
import SalesEntitySearch from "../../../Components/Sales/SalesEntitySearch.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import { dateOnly } from "../../../Components/Sales/salesFormat";

// Warranties index (F8.15): search by card
// number, serial, customer name or invoice
// number; status and expired filters. The
// filters are a plain GET form; the server
// re-applies them inside the business scope.
const props = defineProps<{
    business: { id: number; name: string };
    warranties: {
        data: {
            id: number;
            warranty_number: string;
            status: string;
            is_expired: boolean;
            serial_number: string | null;
            lot_number: string | null;
            coverage_start_date: string;
            coverage_end_date: string;
            customer: { id: number; name: string; code: string } | null;
            product: { id: number; name_ar: string; sku: string | null } | null;
            invoice: { id: number; document_number: string } | null;
            created_at: string;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: {
        q: string | null;
        status: string | null;
        expired: string | null;
        customer_id?: string | null;
        product_id?: string | null;
        expiry_from?: string | null;
        expiry_to?: string | null;
    };
    customers?: { id: number; name: string; code: string; phone: string | null }[];
    products?: { id: number; name_ar: string; sku: string | null }[];
    statuses: string[];
    canManage: boolean;
}>();

const customerFilterId = ref<number | null>(
    props.filters.customer_id ? Number(props.filters.customer_id) : null,
);
const productFilterId = ref<number | null>(
    props.filters.product_id ? Number(props.filters.product_id) : null,
);
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-6xl flex-col gap-6">
            <SalesPageHeader :title="$t('warranty.warranties')">
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/sales/warranties/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("warranty.register") }}
                </a>
                <a
                    :href="`/businesses/${props.business.id}/sales/invoices`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.invoices") }}
                </a>
            </SalesPageHeader>

            <SalesFilterBar :clear-href="`/businesses/${props.business.id}/sales/warranties`">
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.search_placeholder") }}
                    <input
                        type="text"
                        name="q"
                        :value="props.filters.q ?? ''"
                        :placeholder="$t('warranty.search_placeholder')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.status") }}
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
                            {{
                                status === "voided"
                                    ? $t("warranty.voided_label")
                                    : $t(`warranty.${status}`)
                            }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.expired_label") }}
                    <select
                        name="expired"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("sales.all") }}</option>
                        <option value="1" :selected="props.filters.expired === '1'">
                            {{ $t("warranty.expired_label") }}
                        </option>
                        <option value="0" :selected="props.filters.expired === '0'">
                            {{ $t("warranty.active") }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.customer") }}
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
                    {{ $t("warranty.product") }}
                    <SalesEntitySearch
                        v-model="productFilterId"
                        name="product_id"
                        allow-clear
                        :placeholder="$t('sales.entity_search_placeholder')"
                        :options="
                            (props.products ?? []).map((product) => ({
                                id: product.id,
                                label: product.name_ar,
                                sublabel: product.sku,
                            }))
                        "
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.expiry_from") }}
                    <input
                        type="date"
                        name="expiry_from"
                        :value="props.filters.expiry_from ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.expiry_to") }}
                    <input
                        type="date"
                        name="expiry_to"
                        :value="props.filters.expiry_to ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
            </SalesFilterBar>

            <EmptyState
                v-if="props.warranties.data.length === 0"
                :title="$t('sales_pages.empty_title')"
                :message="$t('sales_pages.empty_message')"
            />

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("warranty.warranty_number") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("warranty.customer") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("warranty.product") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("warranty.invoice") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("warranty.serial_number") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("warranty.coverage") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("warranty.status") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="warranty in props.warranties.data"
                            :key="warranty.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${props.business.id}/sales/warranties/${warranty.id}`"
                                    class="text-cyan-700 underline"
                                >
                                    {{ warranty.warranty_number }}
                                </a>
                            </td>
                            <td class="px-4 py-2">{{ warranty.customer?.name }}</td>
                            <td class="px-4 py-2">{{ warranty.product?.name_ar }}</td>
                            <td class="px-4 py-2">
                                <a
                                    v-if="warranty.invoice !== null"
                                    :href="`/businesses/${props.business.id}/sales/invoices/${warranty.invoice.id}`"
                                    class="text-cyan-700 underline"
                                >
                                    {{ warranty.invoice.document_number }}
                                </a>
                                <span v-else>—</span>
                            </td>
                            <td class="px-4 py-2">{{ warranty.serial_number ?? "—" }}</td>
                            <td class="px-4 py-2">
                                {{ $date(dateOnly(warranty.coverage_start_date)) }} —
                                {{ $date(dateOnly(warranty.coverage_end_date)) }}
                            </td>
                            <td class="px-4 py-2">
                                <SalesStatusBadge
                                    :status="
                                        warranty.status === 'voided'
                                            ? 'voided'
                                            : warranty.is_expired
                                              ? 'expired'
                                              : 'active'
                                    "
                                    :label="
                                        warranty.status === 'voided'
                                            ? $t('warranty.voided_label')
                                            : warranty.is_expired
                                              ? $t('warranty.expired_label')
                                              : $t('warranty.active')
                                    "
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :links="props.warranties.links" />
        </div>
    </AppLayout>
</template>
