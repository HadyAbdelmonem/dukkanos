<script setup lang="ts">
import { Link } from "@inertiajs/vue3";

interface ReceiptRow {
    id: number;
    document_number: string;
    supplier_name: string;
    warehouse_name: string;
    status: string;
    created_at: string;
}

interface ReturnRow {
    id: number;
    document_number: string;
    supplier_name: string;
    warehouse_name: string;
    status: string;
    created_at: string;
}

interface StockRow {
    product_name: string;
    on_hand: string;
    value_amount: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    receipts: ReceiptRow[];
    returns: ReturnRow[];
    stock: StockRow[];
}>();
</script>

<template>
    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-bold">{{ $t("consignment.title") }}</h1>
            <div class="flex gap-2">
                <Link
                    :href="`/businesses/${props.business.id}/consignment/receipts/create`"
                    class="rounded bg-slate-900 px-3 py-2 text-sm text-white"
                >
                    {{ $t("consignment.create_receipt") }}
                </Link>
                <Link
                    :href="`/businesses/${props.business.id}/consignment/returns/create`"
                    class="rounded border px-3 py-2 text-sm"
                >
                    {{ $t("consignment.create_return") }}
                </Link>
            </div>
        </div>

        <div class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("consignment.stock") }}</h2>
            <p v-if="props.stock.length === 0" class="text-sm text-slate-500">
                {{ $t("consignment.no_stock") }}
            </p>
            <table v-else class="w-full text-sm">
                <thead>
                    <tr class="text-start text-slate-500">
                        <th class="py-1 text-start">{{ $t("consignment.product") }}</th>
                        <th class="py-1 text-start">{{ $t("consignment.on_hand") }}</th>
                        <th class="py-1 text-start">{{ $t("consignment.value_amount") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in props.stock" :key="row.product_name" class="border-t">
                        <td class="py-2">{{ row.product_name }}</td>
                        <td class="py-2">{{ row.on_hand }}</td>
                        <td class="py-2">{{ row.value_amount }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("consignment.receipts") }}</h2>
            <p v-if="props.receipts.length === 0" class="text-sm text-slate-500">
                {{ $t("consignment.no_receipts") }}
            </p>
            <table v-else class="w-full text-sm">
                <thead>
                    <tr class="text-start text-slate-500">
                        <th class="py-1 text-start">{{ $t("consignment.document_number") }}</th>
                        <th class="py-1 text-start">{{ $t("consignment.supplier") }}</th>
                        <th class="py-1 text-start">{{ $t("consignment.warehouse") }}</th>
                        <th class="py-1 text-start">{{ $t("consignment.status") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="receipt in props.receipts" :key="receipt.id" class="border-t">
                        <td class="py-2">
                            <Link
                                :href="`/businesses/${props.business.id}/consignment/receipts/${receipt.id}`"
                                class="font-semibold text-sky-700"
                            >
                                {{ receipt.document_number }}
                            </Link>
                        </td>
                        <td class="py-2">{{ receipt.supplier_name }}</td>
                        <td class="py-2">{{ receipt.warehouse_name }}</td>
                        <td class="py-2">{{ receipt.status }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("consignment.returns") }}</h2>
            <p v-if="props.returns.length === 0" class="text-sm text-slate-500">
                {{ $t("consignment.no_returns") }}
            </p>
            <table v-else class="w-full text-sm">
                <thead>
                    <tr class="text-start text-slate-500">
                        <th class="py-1 text-start">{{ $t("consignment.document_number") }}</th>
                        <th class="py-1 text-start">{{ $t("consignment.supplier") }}</th>
                        <th class="py-1 text-start">{{ $t("consignment.warehouse") }}</th>
                        <th class="py-1 text-start">{{ $t("consignment.status") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in props.returns" :key="item.id" class="border-t">
                        <td class="py-2">
                            <Link
                                :href="`/businesses/${props.business.id}/consignment/returns/${item.id}`"
                                class="font-semibold text-sky-700"
                            >
                                {{ item.document_number }}
                            </Link>
                        </td>
                        <td class="py-2">{{ item.supplier_name }}</td>
                        <td class="py-2">{{ item.warehouse_name }}</td>
                        <td class="py-2">{{ item.status }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
