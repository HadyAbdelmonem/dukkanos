<script setup lang="ts">
import { ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import AttributionBlock, { type AttributionEntry } from "../../../Components/AttributionBlock.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import { dateOnly, money, quantity as qtyText } from "../../../Components/Sales/salesFormat";

// Purchase order show page (Batch B): header with dates,
// expected delivery, payment terms and currency; lines with
// ordered / received / remaining quantities and line totals;
// edit link for drafts, print view for the supplier, and
// confirm-before-cancel/close on the lifecycle actions.
const props = defineProps<{
    attribution?: AttributionEntry[];
    business: { id: number; name: string };
    order: {
        id: number;
        document_number: string;
        status: string;
        notes: string | null;
        expected_delivery_date: string | null;
        payment_terms: string | null;
        currency: string;
        created_at: string;
        supplier: { id: number; name: string; code: string } | null;
        warehouse: { id: number; name: string } | null;
        branch: { id: number; name_ar: string } | null;
        lines: {
            id: number;
            product: { id: number; name_ar: string; sku: string } | null;
            variant: { id: number; name: string } | null;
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
    lineProgress: Record<number, { received_quantity: string; remaining_quantity: string }>;
    canManage: boolean;
}>();

const actionForm = useForm({});
const pendingConfirm = ref<"cancel" | "close" | null>(null);

function approve(): void {
    actionForm.post(`/businesses/${props.business.id}/purchasing/orders/${props.order.id}/approve`);
}

function convert(): void {
    actionForm.post(`/businesses/${props.business.id}/purchasing/orders/${props.order.id}/convert`);
}

function confirmPending(): void {
    const action = pendingConfirm.value;
    pendingConfirm.value = null;
    if (action !== null) {
        actionForm.post(
            `/businesses/${props.business.id}/purchasing/orders/${props.order.id}/${action}`,
        );
    }
}

function lineTotal(quantity: string, unitCost: string): string {
    return (Number(quantity || 0) * Number(unitCost || 0)).toFixed(2);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <AttributionBlock :entries="props.attribution ?? []" />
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
                    class="mt-4 grid grid-cols-[160px_1fr] gap-x-4 gap-y-2 border-t border-slate-200 pt-4 text-sm"
                >
                    <dt class="text-slate-500">{{ $t("purchasing.supplier") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.order.supplier?.name ?? "—" }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.warehouse") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.order.warehouse?.name ?? "—" }}
                    </dd>
                    <dt v-if="props.order.branch" class="text-slate-500">
                        {{ $t("purchasing.branch") }}
                    </dt>
                    <dd v-if="props.order.branch" class="font-medium text-slate-900">
                        {{ props.order.branch.name_ar }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.order_date") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ $datetime(dateOnly(props.order.created_at)) }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.expected_delivery_date") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ $date(dateOnly(props.order.expected_delivery_date)) }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.payment_terms") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.order.payment_terms ?? "—" }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.currency") }}</dt>
                    <dd class="font-medium text-slate-900">{{ props.order.currency }}</dd>
                    <dt class="text-slate-500">{{ $t("purchasing.total_amount") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ money(props.totalAmount, props.order.currency) }}
                    </dd>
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
                                    {{ $t("purchasing.received_quantity") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.remaining_quantity") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.unit_cost") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.line_total") }}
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
                                    <span v-if="line.product?.sku" class="text-slate-500">
                                        ({{ line.product.sku }})
                                    </span>
                                    <span v-if="line.variant">— {{ line.variant.name }}</span>
                                </td>
                                <td class="px-4 py-2">{{ line.unit?.name_ar ?? "—" }}</td>
                                <td class="px-4 py-2">{{ qtyText(line.unit_quantity) }}</td>
                                <td class="px-4 py-2">
                                    {{
                                        qtyText(
                                            props.lineProgress[line.id]?.received_quantity ?? "0",
                                        )
                                    }}
                                </td>
                                <td class="px-4 py-2">
                                    {{
                                        qtyText(
                                            props.lineProgress[line.id]?.remaining_quantity ??
                                                line.unit_quantity,
                                        )
                                    }}
                                </td>
                                <td class="px-4 py-2">
                                    {{ money(line.unit_cost, props.order.currency) }}
                                </td>
                                <td class="px-4 py-2 font-medium">
                                    {{
                                        money(
                                            lineTotal(line.unit_quantity, line.unit_cost),
                                            props.order.currency,
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="mt-3 text-xs text-slate-500">
                    {{ $t("purchasing.order_totals_note") }}
                </p>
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
                            {{ money(invoice.total_amount) }}
                        </span>
                    </li>
                </ul>
            </section>

            <div class="flex flex-wrap gap-2">
                <a
                    :href="`/businesses/${props.business.id}/purchasing/orders/${props.order.id}/print`"
                    target="_blank"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("purchasing.order_print") }}
                </a>
                <template v-if="props.canManage">
                    <a
                        v-if="props.order.status === 'draft'"
                        :href="`/businesses/${props.business.id}/purchasing/orders/${props.order.id}/edit`"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("purchasing.edit_order") }}
                    </a>
                    <button
                        v-if="
                            props.order.status === 'draft' ||
                            props.order.status === 'pending_approval'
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
                        @click="pendingConfirm = 'close'"
                    >
                        {{ $t("purchasing.order_closed") }}
                    </button>
                    <button
                        v-if="props.order.status === 'draft' || props.order.status === 'approved'"
                        type="button"
                        class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                        @click="pendingConfirm = 'cancel'"
                    >
                        {{ $t("purchasing.order_cancelled") }}
                    </button>
                </template>
            </div>

            <ConfirmDialog
                :open="pendingConfirm !== null"
                :title="
                    pendingConfirm === 'cancel'
                        ? $t('purchasing.confirm_cancel_order_title')
                        : $t('purchasing.confirm_close_order_title')
                "
                :message="
                    pendingConfirm === 'cancel'
                        ? $t('purchasing.confirm_cancel_order_message')
                        : $t('purchasing.confirm_close_order_message')
                "
                :confirm-label="
                    pendingConfirm === 'cancel'
                        ? $t('purchasing.order_cancelled')
                        : $t('purchasing.order_closed')
                "
                @confirm="confirmPending"
                @cancel="pendingConfirm = null"
            />
        </div>
    </AppLayout>
</template>
