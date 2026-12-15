<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import ListFilters from "../../../Components/ListFilters.vue";
import Pagination from "../../../Components/Pagination.vue";

// Purchase orders index (F7.2): supplier
// and status filters, paginated list.
const props = defineProps<{
    business: { id: number; name: string };
    orders: {
        data: {
            id: number;
            document_number: string;
            status: string;
            total_amount: string;
            supplier: { id: number; name: string } | null;
            created_at: string;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    suppliers: { id: number; name: string }[];
    filters: {
        supplier_id: string | null;
        status: string | null;
        date_from: string | null;
        date_to: string | null;
        search: string | null;
    };
    canManage: boolean;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("purchasing.orders") }}</h1>
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/purchasing/orders/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("purchasing.create_order") }}
                </a>
            </div>

            <ListFilters
                :filters="props.filters"
                :suppliers="props.suppliers"
                :suppliers-url="`/businesses/${props.business.id}/purchasing/orders/supplier-lookup`"
                :statuses="[
                    'draft',
                    'pending_approval',
                    'approved',
                    'partially_received',
                    'received',
                    'closed',
                    'cancelled',
                ]"
                status-prefix="purchasing"
                lang-prefix="purchasing"
                :clear-href="`/businesses/${props.business.id}/purchasing/orders`"
            />

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.order_number") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.supplier") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.date") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.total") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="props.orders.data.length === 0">
                            <td colspan="5" class="px-4 py-6 text-center text-slate-500">
                                {{ $t("purchasing.no_results") }}
                            </td>
                        </tr>
                        <tr
                            v-for="order in props.orders.data"
                            :key="order.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${props.business.id}/purchasing/orders/${order.id}`"
                                    class="text-cyan-700 underline"
                                >
                                    {{ order.document_number }}
                                </a>
                            </td>
                            <td class="px-4 py-2">{{ order.supplier?.name }}</td>
                            <td class="px-4 py-2">
                                <span
                                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                                >
                                    {{ $t(`purchasing.${order.status}`) }}
                                </span>
                            </td>
                            <td class="px-4 py-2">{{ $datetime(order.created_at) }}</td>
                            <td class="px-4 py-2">{{ order.total_amount }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination :links="props.orders.links" />
        </div>
    </AppLayout>
</template>
