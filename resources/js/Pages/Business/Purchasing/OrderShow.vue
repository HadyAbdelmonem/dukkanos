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
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 class="text-2xl font-bold">
                            {{ props.order.document_number }}
                        </h1>
                        <p v-if="props.order.notes" class="mt-1 text-sm text-slate-500">
                            {{ props.order.notes }}
                        </p>
                    </div>
                    <span
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                    >
                        {{ $t(`purchasing.${props.order.status}`) }}
                    </span>
                </div>
                <dl
                    class="mt-4 grid grid-cols-[140px_1fr] gap-x-4 gap-y-2 border-t border-slate-200 pt-4 text-sm"
                >
                    <dt class="text-slate-500">{{ $t("purchasing.supplier") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.order.supplier?.name ?? "—" }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.warehouse") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.order.warehouse?.name ?? "—" }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.total_amount") }}</dt>
                    <dd class="font-medium text-slate-900">{{ props.totalAmount }}</dd>
                </dl>
            </div>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("purchasing.lines") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.product") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.unit") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.quantity") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.unit_cost") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="line in props.order.lines"
                                :key="line.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    {{ line.product?.name_ar }}
                                    <span v-if="line.variant">— {{ line.variant.name_ar }}</span>
                                </td>
                                <td class="px-4 py-2">{{ line.unit?.name_ar }}</td>
                                <td class="px-4 py-2">{{ line.unit_quantity }}</td>
                                <td class="px-4 py-2">{{ line.unit_cost }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section
                v-if="props.order.invoices.length > 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("purchasing.order_invoices") }}</h2>
                <ul class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="invoice in props.order.invoices"
                        :key="invoice.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <a
                            :href="`/businesses/${props.business.id}/purchasing/invoices/${invoice.id}`"
                            class="font-medium text-cyan-700 underline"
                        >
                            {{ invoice.document_number }}
                        </a>
                        <span>
                            {{ $t(`purchasing.${invoice.status}`) }} —
                            {{ invoice.total_amount }}
                        </span>
                    </li>
                </ul>
            </section>

            <div v-if="props.canManage" class="flex flex-wrap gap-2">
                <button
                    v-if="
                        props.order.status === 'draft' || props.order.status === 'pending_approval'
                    "
                    type="button"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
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
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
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
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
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
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="close"
                >
                    {{ $t("purchasing.order_closed") }}
                </button>
                <button
                    v-if="props.order.status === 'draft' || props.order.status === 'approved'"
                    type="button"
                    class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                    @click="cancel"
                >
                    {{ $t("purchasing.order_cancelled") }}
                </button>
            </div>
        </div>
    </AppLayout>
</template>
