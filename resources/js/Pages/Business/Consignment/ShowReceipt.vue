<script setup lang="ts">
import { computed, ref } from "vue";
import { Link, useForm, usePage } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import AttributionBlock, { type AttributionEntry } from "../../../Components/AttributionBlock.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";

// Consignment receipt show (Batch D): translated status badge,
// date and total value, SKU + line totals, print view for the
// consignor, and the receive action gated on the shared
// `permissions` prop with a confirmation first.
interface ReceiptLine {
    id: number;
    product_name: string;
    sku: string;
    quantity: string;
    agreed_unit_cost: string;
    line_total: string;
    quantity_remaining: string;
}

const props = defineProps<{
    attribution?: AttributionEntry[];
    business: { id: number; name: string };
    receipt: {
        id: number;
        document_number: string;
        supplier_name: string;
        warehouse_name: string;
        status: string;
        notes: string | null;
        created_at: string;
        total_value: string;
        lines: ReceiptLine[];
    };
}>();

const page = usePage<{ permissions?: string[] }>();
const canManage = computed(
    () =>
        page.props.permissions === undefined ||
        page.props.permissions.includes("consignment.manage"),
);

function statusClass(status: string): string {
    return (
        {
            draft: "bg-amber-100 text-amber-800",
            received: "bg-emerald-100 text-emerald-800",
            posted: "bg-emerald-100 text-emerald-800",
            cancelled: "bg-red-100 text-red-800",
        }[status] ?? "bg-slate-100 text-slate-700"
    );
}

const form = useForm({});
const confirmOpen = ref(false);

function confirmReceive(): void {
    confirmOpen.value = false;
    form.post(`/businesses/${props.business.id}/consignment/receipts/${props.receipt.id}/receive`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <AttributionBlock :entries="props.attribution ?? []" />
            <div
                class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ props.receipt.document_number }}</h1>
                <div class="flex flex-wrap gap-2">
                    <a
                        :href="`/businesses/${props.business.id}/consignment/receipts/${props.receipt.id}/print`"
                        target="_blank"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("consignment.print") }}
                    </a>
                    <button
                        v-if="canManage && props.receipt.status === 'draft'"
                        type="button"
                        :disabled="form.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                        @click="confirmOpen = true"
                    >
                        {{ $t("consignment.receive") }}
                    </button>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm">
                <dl class="grid grid-cols-[140px_1fr] gap-x-4 gap-y-2">
                    <dt class="text-slate-500">{{ $t("consignment.supplier") }}</dt>
                    <dd class="font-medium text-slate-900">{{ props.receipt.supplier_name }}</dd>
                    <dt class="text-slate-500">{{ $t("consignment.warehouse") }}</dt>
                    <dd class="font-medium text-slate-900">{{ props.receipt.warehouse_name }}</dd>
                    <dt class="text-slate-500">{{ $t("consignment.status") }}</dt>
                    <dd>
                        <span
                            :class="`rounded-full px-2 py-0.5 text-xs font-medium ${statusClass(props.receipt.status)}`"
                        >
                            {{ $t(`consignment.${props.receipt.status}`) }}
                        </span>
                    </dd>
                    <dt class="text-slate-500">{{ $t("consignment.date") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ $datetime(props.receipt.created_at) }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("consignment.total_value") }}</dt>
                    <dd class="font-medium text-slate-900">{{ props.receipt.total_value }}</dd>
                    <template v-if="props.receipt.notes">
                        <dt class="text-slate-500">{{ $t("consignment.notes") }}</dt>
                        <dd class="font-medium text-slate-900">{{ props.receipt.notes }}</dd>
                    </template>
                </dl>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("consignment.lines") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.product") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.quantity") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.agreed_unit_cost") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.line_total") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.quantity_remaining") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="line in props.receipt.lines"
                                :key="line.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">{{ line.product_name }} ({{ line.sku }})</td>
                                <td class="px-4 py-2">{{ line.quantity }}</td>
                                <td class="px-4 py-2">{{ line.agreed_unit_cost }}</td>
                                <td class="px-4 py-2">{{ line.line_total }}</td>
                                <td class="px-4 py-2">{{ line.quantity_remaining }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <Link
                :href="`/businesses/${props.business.id}/consignment`"
                class="text-sm font-medium text-cyan-700 hover:underline"
            >
                {{ $t("consignment.back") }}
            </Link>

            <ConfirmDialog
                :open="confirmOpen"
                :title="$t('consignment.confirm_receive_title')"
                :message="$t('consignment.confirm_receive_message')"
                :confirm-label="$t('consignment.receive')"
                @confirm="confirmReceive"
                @cancel="confirmOpen = false"
            />
        </div>
    </AppLayout>
</template>
