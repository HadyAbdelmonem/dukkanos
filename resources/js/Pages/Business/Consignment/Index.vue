<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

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
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("consignment.title") }}</h1>
                <div class="flex flex-wrap gap-2">
                    <Link
                        :href="`/businesses/${props.business.id}/consignment/receipts/create`"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("consignment.create_receipt") }}
                    </Link>
                    <Link
                        :href="`/businesses/${props.business.id}/consignment/returns/create`"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("consignment.create_return") }}
                    </Link>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("consignment.stock") }}</h2>
                <p v-if="props.stock.length === 0" class="mt-3 text-sm text-slate-500">
                    {{ $t("consignment.no_stock") }}
                </p>
                <div v-else class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.product") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.on_hand") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.value_amount") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in props.stock"
                                :key="row.product_name"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">{{ row.product_name }}</td>
                                <td class="px-4 py-2">{{ row.on_hand }}</td>
                                <td class="px-4 py-2">{{ row.value_amount }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("consignment.receipts") }}</h2>
                <p v-if="props.receipts.length === 0" class="mt-3 text-sm text-slate-500">
                    {{ $t("consignment.no_receipts") }}
                </p>
                <div v-else class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.document_number") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.supplier") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.warehouse") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.status") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="receipt in props.receipts"
                                :key="receipt.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    <Link
                                        :href="`/businesses/${props.business.id}/consignment/receipts/${receipt.id}`"
                                        class="font-medium text-cyan-700 hover:underline"
                                    >
                                        {{ receipt.document_number }}
                                    </Link>
                                </td>
                                <td class="px-4 py-2">{{ receipt.supplier_name }}</td>
                                <td class="px-4 py-2">{{ receipt.warehouse_name }}</td>
                                <td class="px-4 py-2">{{ receipt.status }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("consignment.returns") }}</h2>
                <p v-if="props.returns.length === 0" class="mt-3 text-sm text-slate-500">
                    {{ $t("consignment.no_returns") }}
                </p>
                <div v-else class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.document_number") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.supplier") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.warehouse") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.status") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="item in props.returns"
                                :key="item.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    <Link
                                        :href="`/businesses/${props.business.id}/consignment/returns/${item.id}`"
                                        class="font-medium text-cyan-700 hover:underline"
                                    >
                                        {{ item.document_number }}
                                    </Link>
                                </td>
                                <td class="px-4 py-2">{{ item.supplier_name }}</td>
                                <td class="px-4 py-2">{{ item.warehouse_name }}</td>
                                <td class="px-4 py-2">{{ item.status }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
