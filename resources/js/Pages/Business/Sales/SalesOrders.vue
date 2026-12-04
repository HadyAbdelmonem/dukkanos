<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";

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
    branches: { id: number; name_ar: string }[];
    salespeople: { id: number; name: string }[];
    canManage: boolean;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-6xl flex-col gap-6">
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold">{{ $t("sales.orders") }}</h1>
                <div class="flex gap-2">
                    <a
                        v-if="props.canManage"
                        :href="`/businesses/${props.business.id}/sales/orders/create`"
                        class="rounded bg-cyan-700 px-4 py-2 text-white"
                    >
                        {{ $t("sales.create") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/sales/quotations`"
                        class="rounded border px-4 py-2"
                    >
                        {{ $t("sales.quotations") }}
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
                    {{ $t("sales.salesperson") }}
                    <select name="salesperson_id" class="rounded border p-2">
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
                    <select name="branch_id" class="rounded border p-2">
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
                    <select name="status" class="rounded border p-2">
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
                <label class="flex items-center gap-1 text-sm">
                    <input
                        type="checkbox"
                        name="awaiting"
                        value="1"
                        :checked="props.filters.awaiting === '1'"
                    />
                    {{ $t("sales.awaiting_arrival_only") }}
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
                        <th class="border p-2 text-start">{{ $t("sales.salesperson") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.branch") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.status") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.awaiting_arrival") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.total") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.notes") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.created_at") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="order in props.orders.data" :key="order.id">
                        <td class="border p-2">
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
                        <td class="border p-2">{{ order.customer?.name }}</td>
                        <td class="border p-2">{{ order.salesperson?.name ?? "—" }}</td>
                        <td class="border p-2">{{ order.branch?.name_ar ?? "—" }}</td>
                        <td class="border p-2">{{ $t(`sales.${order.status}`) }}</td>
                        <td class="border p-2">
                            {{ order.awaiting_lines_count > 0 ? order.awaiting_lines_count : "—" }}
                        </td>
                        <td class="border p-2">{{ order.total_amount }}</td>
                        <td class="max-w-40 truncate border p-2" :title="order.notes ?? ''">
                            {{ order.notes ?? "—" }}
                        </td>
                        <td class="border p-2">{{ order.created_at }}</td>
                    </tr>
                </tbody>
            </table>

            <div class="flex gap-2">
                <a
                    v-for="link in props.orders.links"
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
