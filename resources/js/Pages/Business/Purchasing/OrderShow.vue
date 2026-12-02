<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Purchase order show page (F7.2): the
// lines with their quantities and costs,
// the total, the lifecycle buttons
// (approve / convert / close / cancel,
// each gated on the status), and the
// invoices created from this order.
const props = defineProps<{
    business: { id: number; name: string };
    order: {
        id: number;
        document_number: string;
        status: string;
        notes: string | null;
        supplier: { id: number; name: string; code: string } | null;
        warehouse: { id: number; name: string } | null;
        lines: {
            id: number;
            product: { id: number; name_ar: string; sku: string } | null;
            variant: { id: number; name_ar: string } | null;
            unit: { id: number; name_ar: string } | null;
            unit_quantity: string;
            unit_cost: string;
        }[];
        invoices: {
            id: number;
            document_number: string;
            status: string;
            total_amount: string;
        }[];
    };
    totalAmount: string;
    canManage: boolean;
}>();

const actionForm = useForm({});

function approve(): void {
    actionForm.post(`/businesses/${props.business.id}/purchasing/orders/${props.order.id}/approve`);
}

function convert(): void {
    actionForm.post(`/businesses/${props.business.id}/purchasing/orders/${props.order.id}/convert`);
}

function close(): void {
    actionForm.post(`/businesses/${props.business.id}/purchasing/orders/${props.order.id}/close`);
}

function cancel(): void {
    actionForm.post(`/businesses/${props.business.id}/purchasing/orders/${props.order.id}/cancel`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-4xl flex-col gap-6">
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold">
                    {{ props.order.document_number }}
                </h1>
                <span>{{ $t(`purchasing.${props.order.status}`) }}</span>
            </div>

            <p>{{ props.order.supplier?.name }} — {{ props.order.warehouse?.name }}</p>

            <table class="w-full border">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="border p-2 text-start">{{ $t("purchasing.product") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.unit") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.quantity") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.unit_cost") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="line in props.order.lines" :key="line.id">
                        <td class="border p-2">
                            {{ line.product?.name_ar }}
                            <span v-if="line.variant">— {{ line.variant.name_ar }}</span>
                        </td>
                        <td class="border p-2">{{ line.unit?.name_ar }}</td>
                        <td class="border p-2">{{ line.unit_quantity }}</td>
                        <td class="border p-2">{{ line.unit_cost }}</td>
                    </tr>
                </tbody>
            </table>

            <p>{{ $t("purchasing.total_amount") }}: {{ props.totalAmount }}</p>

            <div v-if="props.order.invoices.length > 0" class="flex flex-col gap-2">
                <h2 class="text-lg font-bold">{{ $t("purchasing.order_invoices") }}</h2>
                <ul class="list-disc ps-6">
                    <li v-for="invoice in props.order.invoices" :key="invoice.id">
                        <a
                            :href="`/businesses/${props.business.id}/purchasing/invoices/${invoice.id}`"
                            class="text-cyan-700 underline"
                        >
                            {{ invoice.document_number }}
                        </a>
                        — {{ $t(`purchasing.${invoice.status}`) }} — {{ invoice.total_amount }}
                    </li>
                </ul>
            </div>

            <div v-if="props.canManage" class="flex flex-wrap gap-2">
                <button
                    v-if="
                        props.order.status === 'draft' || props.order.status === 'pending_approval'
                    "
                    type="button"
                    class="rounded bg-cyan-700 px-4 py-2 text-white"
                    @click="approve"
                >
                    {{ $t("purchasing.order_approved") }}
                </button>
                <button
                    v-if="
                        props.order.status === 'approved' ||
                        props.order.status === 'partially_received' ||
                        props.order.status === 'received'
                    "
                    type="button"
                    class="rounded bg-cyan-700 px-4 py-2 text-white"
                    @click="convert"
                >
                    {{ $t("purchasing.order_converted") }}
                </button>
                <a
                    v-if="
                        props.order.status === 'approved' ||
                        props.order.status === 'partially_received' ||
                        props.order.status === 'received'
                    "
                    :href="`/businesses/${props.business.id}/purchasing/orders/${props.order.id}/receipts/create`"
                    class="rounded bg-cyan-700 px-4 py-2 text-white"
                >
                    {{ $t("purchasing.create_receipt") }}
                </a>
                <button
                    v-if="
                        props.order.status === 'approved' ||
                        props.order.status === 'partially_received' ||
                        props.order.status === 'received'
                    "
                    type="button"
                    class="rounded border px-4 py-2"
                    @click="close"
                >
                    {{ $t("purchasing.order_closed") }}
                </button>
                <button
                    v-if="props.order.status === 'draft' || props.order.status === 'approved'"
                    type="button"
                    class="rounded border px-4 py-2 text-red-700"
                    @click="cancel"
                >
                    {{ $t("purchasing.order_cancelled") }}
                </button>
            </div>
        </div>
    </AppLayout>
</template>
