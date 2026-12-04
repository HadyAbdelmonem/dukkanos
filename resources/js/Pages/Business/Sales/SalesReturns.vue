<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";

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
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold">{{ $t("sales.returns") }}</h1>
                <div class="flex gap-2">
                    <a
                        v-if="props.canManage"
                        :href="`/businesses/${props.business.id}/sales/returns/create`"
                        class="rounded bg-cyan-700 px-4 py-2 text-white"
                    >
                        {{ $t("sales.create") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/sales/invoices`"
                        class="rounded border px-4 py-2"
                    >
                        {{ $t("sales.invoices") }}
                    </a>
                </div>
            </div>

            <form method="get" class="flex flex-wrap items-end gap-2 rounded border p-3">
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.document_number") }}
                    <input
                        type="text"
                        name="q"
                        :value="props.filters.q ?? ''"
                        :placeholder="$t('sales.search_document')"
                        class="rounded border p-2"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.customer") }}
                    <select name="customer_id" class="rounded border p-2">
                        <option value="">{{ $t("sales.all") }}</option>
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
                    <select name="status" class="rounded border p-2">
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
                    <select name="return_type" class="rounded border p-2">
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
                    <select name="disposition" class="rounded border p-2">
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
                        class="rounded border p-2"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.to") }}
                    <input
                        type="date"
                        name="date_to"
                        :value="props.filters.date_to ?? ''"
                        class="rounded border p-2"
                    />
                </label>
                <button type="submit" class="rounded bg-cyan-700 px-4 py-2 text-white">
                    {{ $t("sales.filters") }}
                </button>
            </form>

            <table class="w-full border">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="border p-2 text-start">{{ $t("sales.document_number") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.customer") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.linked_invoice") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.return_type") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.disposition") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.status") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.settlement") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.total") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.created_at") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="salesReturn in props.returns.data" :key="salesReturn.id">
                        <td class="border p-2">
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
                        <td class="border p-2">{{ salesReturn.customer?.name }}</td>
                        <td class="border p-2">
                            <a
                                v-if="salesReturn.invoice !== null"
                                :href="`/businesses/${props.business.id}/sales/invoices/${salesReturn.invoice.id}`"
                                class="text-cyan-700 underline"
                            >
                                {{ salesReturn.invoice.document_number }}
                            </a>
                            <span v-else>—</span>
                        </td>
                        <td class="border p-2">
                            {{ $t(`sales.return_${salesReturn.return_type}`) }}
                        </td>
                        <td class="border p-2">
                            {{ $t(`sales.disposition_${salesReturn.disposition}`) }}
                        </td>
                        <td class="border p-2">{{ $t(`sales.${salesReturn.status}`) }}</td>
                        <td class="border p-2">
                            {{ $t(`sales.settlement_${salesReturn.settlement}`) }}
                        </td>
                        <td class="border p-2">{{ salesReturn.total_amount }}</td>
                        <td class="border p-2">{{ salesReturn.created_at }}</td>
                    </tr>
                </tbody>
            </table>

            <div class="flex gap-2">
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
