<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";

// Purchase orders index (F7.2): supplier
// and status filters, paginated list.
const props = defineProps<{
    business: { id: number; name: string };
    orders: {
        data: {
            id: number;
            document_number: string;
            status: string;
            supplier: { id: number; name: string } | null;
            created_at: string;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    suppliers: { id: number; name: string }[];
    canManage: boolean;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-4xl flex-col gap-6">
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold">{{ $t("purchasing.orders") }}</h1>
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/purchasing/orders/create`"
                    class="rounded bg-cyan-700 px-4 py-2 text-white"
                >
                    {{ $t("purchasing.create_order") }}
                </a>
            </div>

            <table class="w-full border">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="border p-2 text-start">
                            {{ $t("purchasing.document_number") }}
                        </th>
                        <th class="border p-2 text-start">{{ $t("purchasing.supplier") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.status") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="order in props.orders.data" :key="order.id">
                        <td class="border p-2">
                            <a
                                :href="`/businesses/${props.business.id}/purchasing/orders/${order.id}`"
                                class="text-cyan-700 underline"
                            >
                                {{ order.document_number }}
                            </a>
                        </td>
                        <td class="border p-2">{{ order.supplier?.name }}</td>
                        <td class="border p-2">{{ $t(`purchasing.${order.status}`) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
